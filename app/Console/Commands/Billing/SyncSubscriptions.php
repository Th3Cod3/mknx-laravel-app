<?php

namespace App\Console\Commands\Billing;

use App\Enums\Billing\SubscriptionCreationStatus;
use App\Enums\Memberships\PlanKind;
use App\Models\Billing\BillingSubscription;
use App\Models\User;
use App\Services\Billing\WordPressPaymentSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Mollie\Api\Exceptions\MollieException;
use Mollie\Api\Exceptions\RequestException;
use Mollie\Api\Http\Requests\GetSubscriptionRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Payment;
use Mollie\Api\Resources\Subscription;
use Mollie\Api\Types\SubscriptionStatus;
use UnexpectedValueException;

use function Laravel\Prompts\search;
use function Laravel\Prompts\select;

#[Signature('billing:sync-subscriptions
    {--origin= : Filter by wordpress or laravel; omit the value to choose}
    {--user= : Filter by buyer name or email; omit the value to search}
    {--subscription= : Limit the sync to one Mollie subscription ID}
    {--apply : Save verified subscription details to Laravel}')]
#[Description('Preview or sync verified Mollie subscription details for Laravel and WordPress purchases')]
class SyncSubscriptions extends Command
{
    public const string REQUESTED = 'migration:sync-requested';
    public const string REPORT = 'migration:sync-report';
    private const array ORIGINS = ['wordpress' => 'WordPress', 'laravel' => 'Laravel'];

    public function handle(MollieApiClient $mollie): int
    {
        if (!config('features.migration_mode')) {
            return $this->runSync($mollie);
        }
        if ($this->option('origin') !== 'wordpress') {
            $this->error('Migration mode requires --origin=wordpress.');

            return self::FAILURE;
        }
        $lock = Cache::lock('migration:sync-running', 3600);
        if (!$lock->get()) {
            $this->warn('Another migration sync is running.');

            return self::FAILURE;
        }

        try {
            $full = $this->option('apply') && !$this->option('user') && !$this->option('subscription');
            if ($full) {
                Cache::forget(self::REQUESTED);
                Cache::put(self::REPORT, 'Sync started at ' . now()->toIso8601String(), 3600);
            }
            $result = $this->runSync($mollie);
            if ($full && $result !== self::SUCCESS && str_starts_with((string) Cache::get(self::REPORT), 'Sync started')) {
                Cache::put(self::REPORT, 'Sync did not complete. Check the scheduler logs and live Mollie configuration.', 86400);
            }

            return $result;
        } finally {
            $lock->release();
        }
    }

    private function runSync(MollieApiClient $mollie): int
    {
        $key = config('mollie.key');
        if (!is_string($key) || !preg_match('/\A(live|test)_.+/', $key, $matches)) {
            $this->error('Configure a live or test Mollie API key.');

            return self::FAILURE;
        }

        $mode = $matches[1];
        $apply = (bool) $this->option('apply');
        $providerId = $this->option('subscription');
        if ($this->input->hasParameterOption('--subscription') && !preg_match('/\Asub_[a-zA-Z0-9_-]+\z/', (string) $providerId)) {
            $this->error('Provide a Mollie subscription ID with --subscription.');

            return self::FAILURE;
        }

        $origin = $this->option('origin');
        if ($this->input->hasParameterOption('--origin')) {
            if (blank($origin) && $this->input->isInteractive()) {
                $origin = select('Billing origin', self::ORIGINS);
            }
            if (!isset(self::ORIGINS[$origin])) {
                $this->error('Provide --origin=wordpress or --origin=laravel.');

                return self::FAILURE;
            }
        }
        if ($mode === 'test') {
            if ($origin === 'wordpress') {
                $this->error('A live Mollie credential is required to verify imported WordPress subscriptions.');

                return self::FAILURE;
            }
            if ($origin === null) {
                $this->info('Test mode: skipping live WordPress imports.');
                $origin = 'laravel';
            }
        }

        $buyerId = null;
        if ($this->input->hasParameterOption('--user')) {
            $buyerId = $this->resolveBuyer(trim((string) $this->option('user')));
            if (blank($buyerId)) {
                return self::FAILURE;
            }
        }

        $query = $this->subscriptions()
            ->when(config('features.migration_mode'), fn ($query) => $query->where('billing_owner', 'wordpress'))
            ->when($origin !== null, fn (Builder $query) => $query->where('billing_origin', $origin))
            ->when($buyerId !== null, fn (Builder $query) => $query->whereHas('purchase', fn ($query) => $query->where('buyer_user_id', $buyerId)))
            ->when(is_string($providerId), fn (Builder $query) => $query->where('provider_subscription_id', $providerId));
        $counts = ['changed' => 0, 'unchanged' => 0, 'review' => 0];
        $activeByMember = [];
        $verifiedStatuses = [];

        foreach ($query->lazyById() as $subscription) {
            $result = $this->syncSubscription($subscription, $mollie, $mode, $apply);
            $counts[$result]++;
            if ($result === 'review') {
                continue;
            }
            $verifiedStatuses[$subscription->status] = ($verifiedStatuses[$subscription->status] ?? 0) + 1;
            if ($subscription->status === 'active' && $subscription->purchase?->person_id) {
                $activeByMember[$subscription->purchase->person_id][] = $subscription->provider_subscription_id;
            }
        }

        if (array_sum($counts) === 0) {
            $this->warn('No subscriptions matched.');
            if (config('features.migration_mode') && $apply && !$providerId && !$buyerId) {
                Cache::put(self::REPORT, 'No linked WordPress subscriptions to check.', 86400);
            }

            return $providerId !== null || $buyerId !== null ? self::FAILURE : self::SUCCESS;
        }

        $summary = $apply ? 'Sync' : 'Preview (no changes saved)';
        $changed = $apply ? 'updated' : 'would update';
        $this->info("{$summary}: {$counts['changed']} {$changed}, {$counts['unchanged']} unchanged, {$counts['review']} need review.");

        ksort($verifiedStatuses);
        foreach ($verifiedStatuses as $status => $total) {
            $this->line("Verified Mollie status: {$status} — {$total}.");
        }
        $conflicts = array_filter($activeByMember, fn ($ids) => count($ids) > 1);
        foreach ($conflicts as $ids) {
            $this->warn('Review multiple active subscriptions for one member: ' . implode(', ', $ids) . '.');
        }
        if (config('features.migration_mode') && $apply && !$providerId && !$buyerId) {
            $verified = array_sum($verifiedStatuses);
            $multiple = count($conflicts);
            Cache::put(self::REPORT, now()->toIso8601String()
                . " · {$verified} verified · {$counts['review']} need review · {$multiple} members with multiple active subscriptions.", 86400);
        }

        return $counts['review'] > 0 || $conflicts ? self::FAILURE : self::SUCCESS;
    }

    private function resolveBuyer(string $term): ?string
    {
        if ($term === '') {
            if (!$this->input->isInteractive()) {
                $this->error('Provide a buyer name or email with --user.');

                return null;
            }

            return (string) search('Search buyers by email or name', $this->buyerOptions(...), hint: 'Type to search. Refine your search to narrow the first 20 matches.');
        }

        $buyers = $this->buyerOptions($term);
        if (count($buyers) === 1) {
            return array_key_first($buyers);
        }
        if ($buyers !== [] && $this->input->isInteractive()) {
            return (string) select('Choose a buyer', $buyers);
        }

        $this->error($buyers === [] ? 'No matching buyer.' : 'Multiple buyers matched. Provide a unique email with --user.');

        return null;
    }

    /** @return array<string, string> */
    private function buyerOptions(?string $term): array
    {
        $term = trim((string) $term);
        $words = preg_split('/\s+/', $term, flags: PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            return [];
        }

        $query = User::query()->with('person:id,first_name,last_name');
        if (filter_var($term, FILTER_VALIDATE_EMAIL)) {
            $query->where('email', $term);
        } else {
            foreach ($words as $word) {
                $query->where(fn ($query) => $query
                    ->whereLike('email', "%{$word}%")
                    ->orWhereHas('person', fn ($query) => $query
                        ->whereLike('first_name', "%{$word}%")
                        ->orWhereLike('last_name', "%{$word}%")));
            }
        }

        return $query->orderBy('email')->limit(20)
            ->get(['id', 'person_id', 'email'])
            ->mapWithKeys(fn (User $user) => [$user->id => $user->getAttribute('name') . " ({$user->email})"])
            ->all();
    }

    /** @return Builder<BillingSubscription> */
    private function subscriptions(): Builder
    {
        return BillingSubscription::query()->with(['purchase', 'customer'])
            ->whereHas('purchase', fn (Builder $query) => $query
                ->where('kind', PlanKind::Recurring)
                ->where(fn ($query) => $query->where('billing_origin', 'laravel')
                    ->orWhere(fn ($query) => $query->where('billing_origin', 'wordpress')
                        ->where('checkout_token', 'like', 'wordpress-registration-%'))));
    }

    /** @return 'changed'|'unchanged'|'review' */
    private function syncSubscription(BillingSubscription $subscription, MollieApiClient $mollie, string $mode, bool $apply): string
    {
        $purchase = $subscription->purchase;
        $customer = $subscription->customer;
        $providerId = $subscription->provider_subscription_id;
        $customerId = $customer?->provider_customer_id;

        if ($purchase === null || $customer === null || $subscription->billing_origin !== $purchase->billing_origin
            || $customer->billing_origin !== $purchase->billing_origin
            || ($purchase->isLaravelCheckout() && ($purchase->status !== 'paid' || $subscription->billing_owner !== 'laravel'
                || !in_array($subscription->creation_status, [null, SubscriptionCreationStatus::Completed], true)))
            || $customer->payer_user_id !== $purchase->buyer_user_id
            || $providerId === null || !preg_match('/\Asub_[a-zA-Z0-9_-]+\z/', $providerId)
            || !preg_match('/\Acst_[a-zA-Z0-9_-]+\z/', $customerId)) {
            $this->warn("Review {$subscription->id}: missing or inconsistent Mollie references or payer.");

            return 'review';
        }

        try {
            $remote = $mollie->send(new GetSubscriptionRequest($customerId, $providerId));
        } catch (MollieException $exception) {
            $reason = $exception instanceof RequestException ? "Mollie returned HTTP {$exception->getStatusCode()}" : 'Mollie request failed';
            $this->warn("Review {$providerId}: {$reason}.");

            return 'review';
        }

        if (!$remote instanceof Subscription || $remote->mode !== $mode
            || $remote->id !== $providerId || $remote->customerId !== $customerId
            || ($purchase->isLaravelCheckout() && data_get($remote->metadata, 'purchase_id') !== $purchase->id)) {
            $this->warn("Review {$providerId}: Mollie did not return the matching {$mode} subscription, customer and purchase.");

            return 'review';
        }

        $metadata = [
            'status' => $remote->status,
            'provider_amount' => $remote->amount->value ?? null,
            'provider_currency' => $remote->amount->currency ?? null,
            'provider_interval' => $remote->interval,
            'provider_next_payment_date' => $remote->nextPaymentDate,
        ];
        $details = Validator::make($metadata, [
            'status' => ['required', Rule::in(SubscriptionStatus::all())],
            'provider_amount' => ['required', 'string', 'regex:/\A\d{1,8}(?:\.\d{1,2})?\z/'],
            'provider_currency' => ['required', 'string', 'regex:/\A[A-Z]{3}\z/'],
            'provider_interval' => ['required', 'string', 'max:255'],
            'provider_next_payment_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if ($details->fails()) {
            $fields = implode(', ', $details->errors()->keys());
            $this->warn("Review {$providerId}: Mollie returned invalid values for {$fields}.");

            return 'review';
        }

        $changes = $subscription->fill($metadata)->getDirty();

        try {
            $payments = config('features.migration_mode')
                ? app(WordPressPaymentSync::class)->fetch($mollie, $subscription) : [];
            $saved = !$apply || $this->saveVerifiedDetails($subscription, $metadata, $payments);
        } catch (MollieException|UnexpectedValueException) {
            $this->warn("Review {$providerId}: could not verify the payment history. No changes saved.");

            return 'review';
        }
        if (!$saved) {
            $this->warn("Review {$providerId}: local subscription details changed during the lookup; retry the sync.");

            return 'review';
        }

        if ($changes === []) {
            return 'unchanged';
        }

        if (!$purchase->isLaravelCheckout() && $subscription->provider_synced_at === null) {
            $this->line("{$providerId} imported purchase: {$purchase->currency->value} {$purchase->price}, {$purchase->billing_interval}.");
        }
        foreach (array_keys($changes) as $field) {
            $old = $subscription->getRawOriginal($field) ?? 'not recorded';
            $new = $metadata[$field] ?? 'not scheduled';
            $this->line("{$providerId} {$field}: {$old} -> {$new}");
        }

        return 'changed';
    }

    /**
     * @param array{
     *     status: string,
     *     provider_amount: mixed,
     *     provider_currency: mixed,
     *     provider_interval: string,
     *     provider_next_payment_date: ?string
     * } $metadata
     * @param array<string, Payment> $payments
     */
    private function saveVerifiedDetails(BillingSubscription $subscription, array $metadata, array $payments): bool
    {
        return DB::transaction(function () use ($subscription, $metadata, $payments): bool {
            $current = $this->subscriptions()->whereKey($subscription->getKey())->lockForUpdate()->first();
            if ($current === null || $current->getRawOriginal() !== $subscription->getRawOriginal()
                || $current->customer?->getRawOriginal() !== $subscription->customer?->getRawOriginal()
                || $current->purchase?->getRawOriginal() !== $subscription->purchase?->getRawOriginal()) {
                return false;
            }

            if ($payments && $current->purchase) {
                app(WordPressPaymentSync::class)->save($current, $current->purchase, $payments);
            }

            return $current->update([...$metadata, 'provider_synced_at' => now()]);
        });
    }
}
