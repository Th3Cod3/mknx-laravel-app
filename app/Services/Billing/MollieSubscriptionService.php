<?php

namespace App\Services\Billing;

use App\Enums\Billing\SubscriptionCreationError as CreationError;
use App\Enums\Billing\SubscriptionCreationStatus as CreationStatus;
use App\Models\Billing\BillingSubscription;
use App\Models\Members\AccessGrant;
use App\Services\Memberships\BillingInterval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mollie\Api\Exceptions\MollieException;
use Mollie\Api\Exceptions\RequestException;
use Mollie\Api\Http\Data\Money;
use Mollie\Api\Http\Requests\CreateSubscriptionRequest;
use Mollie\Api\Http\Requests\GetPaginatedSubscriptionsRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Subscription;
use Mollie\Api\Resources\SubscriptionCollection;
use UnexpectedValueException;

/**
 * Create or recover the Mollie subscription after the first payment has granted training access.
 *
 * @see ../../../docs/architecture/payment-workflow.md#recovering-subscription-creation
 */
class MollieSubscriptionService
{
    private const int CLAIM_SECONDS = 90;
    private const int MAX_FIRST_CHARGE_DELAY_DAYS = 3;

    // Leave a margin before Mollie expires the purchase's idempotency key at one hour.
    private const int SAFE_REPLAY_MINUTES = 50;

    public function __construct(private readonly MollieApiClient $mollie) {}

    /**
     * Start or resume setup using the local billing subscription UUID.
     *
     * @return bool False requests another queue attempt. True stops retries, including when staff must review setup.
     */
    public function ensureCreated(string $id, ?string $webhookUrl): bool
    {
        if (config('features.migration_mode')) {
            return false;
        }
        $attempt = $this->claim($id);
        if ($attempt instanceof BillingSubscription) {
            return $this->process($attempt, $webhookUrl);
        }

        return $attempt;
    }

    /**
     * Reserve creation or recovery of one pending subscription for this worker for 90 seconds.
     * The row lock ends before contacting Mollie. Until next_retry_at, other workers must wait.
     *
     * @return BillingSubscription|bool the reserved subscription, false to retry later, or true if no automatic work remains
     */
    private function claim(string $id): BillingSubscription|bool
    {
        return DB::transaction(function () use ($id): BillingSubscription|bool {
            $subscription = BillingSubscription::query()
                ->lockForUpdate()
                ->findOrFail($id);
            if ($subscription->billing_origin !== 'laravel' || $subscription->billing_owner !== 'laravel'
                || $subscription->provider_subscription_id !== null
                || $subscription->status !== 'pending'
                || !in_array($subscription->creation_status, [CreationStatus::Pending, CreationStatus::Creating, CreationStatus::Reconciling], true)) {
                return true;
            }

            if ($subscription->next_retry_at?->isFuture()) {
                return false;
            }

            $subscription->update([
                'creation_status' => $subscription->creation_attempts === 0 ? CreationStatus::Creating : CreationStatus::Reconciling,
                'last_attempt_at' => now(),
                'next_retry_at' => now()->addSeconds(self::CLAIM_SECONDS),
            ]);

            return $subscription;
        });
    }

    /**
     * Validate the purchase and payer before creating a schedule or recovering a previous request.
     *
     * - After a prior request, look for a matching schedule at Mollie before sending another.
     * - Link a single verified match. Stop for review if matches are ambiguous or inconsistent.
     * - If none match, reuse the purchase's idempotency key only within 50 minutes of the first request.
     * - Never create a schedule whose original billing date has passed in The Hague.
     */
    private function process(BillingSubscription $attempt, ?string $webhookUrl): bool
    {
        $attempt->load(['customer', 'purchase.person']);
        $purchase = $attempt->purchase;
        $customer = $attempt->customer;
        $interval = $purchase?->interval?->forMollie();
        if (!$purchase || !$customer || !$purchase->person || !$interval || !$attempt->creation_start_date
            || $purchase->status !== 'paid' || $customer->payer_user_id !== $purchase->buyer_user_id) {
            return $this->finish($attempt, CreationStatus::RequiresReview, CreationError::InvalidCreationDetails);
        }

        if ($attempt->creation_attempts > 0) {
            try {
                $matches = $this->findMatches($customer->provider_customer_id, $purchase->id);
            } catch (MollieException $exception) {
                $code = $exception instanceof RequestException ? $exception->getStatusCode() : null;

                return $this->finish($attempt, CreationStatus::Reconciling, CreationError::LookupFailed, $code);
            }

            if (count($matches) > 1) {
                return $this->finish($attempt, CreationStatus::RequiresReview, CreationError::MultipleMatches);
            }

            if ($matches !== []) {
                $match = $matches[0];
                if ($match->customerId !== $customer->provider_customer_id
                    || ($match->amount->currency ?? null) !== $purchase->currency->value
                    || ($match->amount->value ?? null) !== $purchase->price
                    || BillingInterval::parse($match->interval)?->forMollie() !== $interval
                    || $match->startDate !== $attempt->creation_start_date->toDateString()) {
                    return $this->finish($attempt, CreationStatus::RequiresReview, CreationError::SubscriptionMismatch);
                }

                return $this->link($attempt, $match);
            }

            if (!$attempt->creation_started_at?->gt(now()->subMinutes(self::SAFE_REPLAY_MINUTES))) {
                return $this->finish($attempt, CreationStatus::RequiresReview, CreationError::NoMatchAfterReplayWindow);
            }
        }

        if ($attempt->creation_start_date->toDateString() < now(Config::string('app.gym_timezone'))->toDateString()) {
            return $this->finish($attempt, CreationStatus::RequiresReview, CreationError::BillingDatePassed);
        }

        $request = new CreateSubscriptionRequest(
            customerId: $customer->provider_customer_id,
            amount: new Money($purchase->currency->value, $purchase->price),
            interval: $interval,
            description: $purchase->plan_name . ' — ' . $purchase->person->name,
            startDate: $attempt->creation_start_date,
            webhookUrl: $webhookUrl,
            metadata: ['purchase_id' => $purchase->id],
        );
        if (!$this->recordRequest($attempt)) {
            return false;
        }

        $attempt->creation_status = CreationStatus::Creating;

        try {
            $created = $this->mollie->setIdempotencyKey('gym-subscription-' . $purchase->id)
                ->send($request);

            return $this->link($attempt, $created);
        } catch (MollieException $exception) {
            $code = $exception instanceof RequestException ? $exception->getStatusCode() : null;
            if ($attempt->creation_attempts === 0
                && in_array($code, [Response::HTTP_BAD_REQUEST, Response::HTTP_UNPROCESSABLE_ENTITY], true)) {
                return $this->finish($attempt, CreationStatus::Failed, CreationError::CreationRejected, $code);
            }

            return $this->finish($attempt, CreationStatus::Reconciling, CreationError::CreationUncertain, $code);
        }
    }

    /**
     * Search the payer's schedules by purchase ID across pages. Two matches already require review.
     *
     * @return list<Subscription>
     */
    private function findMatches(string $customerId, string $purchaseId): array
    {
        $page = $this->mollie->send(new GetPaginatedSubscriptionsRequest($customerId, limit: 250));
        if (!$page instanceof SubscriptionCollection) {
            throw new UnexpectedValueException('Invalid Mollie subscription list.');
        }

        $matches = [];
        foreach ($page->getAutoIterator() as $subscription) {
            if (data_get($subscription->metadata, 'purchase_id') === $purchaseId) {
                $matches[] = $subscription;
                if (count($matches) === 2) {
                    break;
                }
            }
        }

        return $matches;
    }

    /**
     * Count the request before sending it so a crash leaves evidence that Mollie may have received it.
     * Keep the original replay deadline. If the claim expired or changed, do not send the request.
     */
    private function recordRequest(BillingSubscription $attempt): bool
    {
        return $this->claimed($attempt)
            ->where('next_retry_at', '>', now())
            ->update([
                'creation_status' => CreationStatus::Creating,
                'creation_started_at' => $attempt->creation_started_at ?? now(),
                'creation_attempts' => $attempt->creation_attempts + 1,
            ]) === 1;
    }

    /** Accept a newly created or recovered schedule only if it has a Mollie ID and is active or pending. */
    private function link(BillingSubscription $attempt, Subscription $remote): bool
    {
        if (!$remote->id || !in_array($remote->status, ['active', 'pending'], true)) {
            return $this->finish($attempt, CreationStatus::RequiresReview, CreationError::InvalidRemoteSubscription);
        }

        if ($remote->startDate !== null && $remote->startDate !== $attempt->creation_start_date?->toDateString()) {
            return $this->finish($attempt, CreationStatus::RequiresReview, CreationError::SubscriptionMismatch, remote: $remote);
        }

        if ($remote->nextPaymentDate === null) {
            return $this->finish($attempt, CreationStatus::Completed, remote: $remote);
        }

        return DB::transaction(function () use ($attempt, $remote): bool {
            $claim = $this->claimed($attempt)
                ->lockForUpdate()
                ->first();
            if (!$claim) {
                return false;
            }

            if (!$this->reconcileFirstPeriod($attempt, $remote)) {
                return $this->finish($attempt, CreationStatus::RequiresReview, CreationError::SubscriptionMismatch, remote: $remote);
            }

            return $this->finish($attempt, CreationStatus::Completed, remote: $remote);
        });
    }

    /**
     * Only extend the original, unadjusted grant. After the requested start date Mollie's
     * current next payment may already belong to a later cycle, especially during recovery.
     */
    private function reconcileFirstPeriod(BillingSubscription $attempt, Subscription $remote): bool
    {
        $purchase = $attempt->purchase;
        $startDate = $attempt->creation_start_date?->toDateString();
        if (!$purchase || !$startDate) {
            return false;
        }

        if ($remote->nextPaymentDate === $startDate) {
            return true;
        }

        $timezone = Config::string('app.gym_timezone');
        $expected = Carbon::parse($startDate, $timezone);
        $interval = $purchase->interval;
        $date = $remote->nextPaymentDate ?? '';
        if (!$interval || $expected->isPast() || !is_string($date) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date)) {
            return false;
        }

        $confirmed = Carbon::createFromFormat('!Y-m-d', $date, $timezone);
        if (!$confirmed || $confirmed->toDateString() !== $date || $confirmed->lt($expected)
            || $confirmed->gt($expected->copy()->addDays(self::MAX_FIRST_CHARGE_DELAY_DAYS))
            || $confirmed->gte($interval->endFrom($expected))) {
            return false;
        }

        $grant = AccessGrant::query()
            ->where('purchase_id', $purchase->id)
            ->whereIn('payment_reference_id', $purchase->payments()
                ->where('billing_subscription_id', $attempt->id)
                ->whereNotNull('confirmed_at')
                ->select('id'))
            ->lockForUpdate()
            ->first();
        if (!$grant?->ends_at?->eq($expected)) {
            return false;
        }

        return $grant->update(['ends_at' => $confirmed->utc()]);
    }

    /** Save the outcome and history together only if this worker still owns the claim. */
    private function finish(
        BillingSubscription $attempt,
        CreationStatus $status,
        ?CreationError $error = null,
        ?int $httpStatus = null,
        ?Subscription $remote = null,
    ): bool {
        $retry = $status === CreationStatus::Reconciling;
        $changes = [
            'creation_status' => $status,
            'next_retry_at' => $retry ? now()->addSeconds(15) : null,
        ];
        if ($error) {
            $changes['errors'] = $this->errorHistory($attempt, $error, $httpStatus);
        }
        if ($remote) {
            $changes['provider_subscription_id'] = $remote->id;
            $changes['status'] = $remote->status;
            if ($status === CreationStatus::Completed) {
                $changes['provider_next_payment_date'] = $remote->nextPaymentDate;
            }
        }

        $updated = $this->claimed($attempt)
            ->update($changes);
        if (!$updated) {
            return false;
        }

        if ($error) {
            Log::warning('Mollie subscription setup incomplete.', [
                'billing_subscription_id' => $attempt->id, 'reason' => $error->value,
            ]);
        }

        return !$retry;
    }

    /**
     * Keep every recorded failure, including failed lookups that do not count as creation requests.
     * Encode the history here because the conditional update bypasses model casts.
     *
     * @see ../../../docs/logic/data-model/billing.md#subscription-error-history
     */
    private function errorHistory(BillingSubscription $attempt, CreationError $error, ?int $httpStatus): string
    {
        $history = $attempt->errors ?? [];
        $claimedAt = $attempt->last_attempt_at ?? throw new UnexpectedValueException('Missing subscription claim time.');
        $entry = [
            'attempt' => (end($history)['attempt'] ?? 0) + 1,
            'attempted_at' => $claimedAt->toIso8601ZuluString(),
            'operation' => $attempt->creation_status === CreationStatus::Creating ? 'create' : 'reconcile',
            'reason' => $error->value,
        ];
        if ($httpStatus !== null) {
            $entry['http_status'] = $httpStatus;
        }
        $history[] = $entry;

        return json_encode($history, JSON_THROW_ON_ERROR);
    }

    /**
     * Match the original claim time so a superseded worker cannot overwrite a newer worker's result.
     *
     * @return Builder<BillingSubscription>
     */
    private function claimed(BillingSubscription $attempt): Builder
    {
        return BillingSubscription::query()
            ->where('id', $attempt->id)
            ->where('billing_origin', 'laravel')
            ->where('billing_owner', 'laravel')
            ->where('status', 'pending')
            ->whereIn('creation_status', [CreationStatus::Creating, CreationStatus::Reconciling])
            ->whereNull('provider_subscription_id')
            ->where('last_attempt_at', $attempt->last_attempt_at);
    }
}
