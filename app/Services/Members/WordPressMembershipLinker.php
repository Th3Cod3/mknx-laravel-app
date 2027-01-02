<?php

namespace App\Services\Members;

use App\Enums\Memberships\Audience;
use App\Enums\Memberships\PlanKind;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\BillingSubscription;
use App\Models\Billing\PaymentReference;
use App\Models\Members\AccessGrant;
use App\Models\Members\Person;
use App\Models\Members\WordPressRegistration;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class WordPressMembershipLinker
{
    public function __construct(
        private readonly MemberAccessService $access,
        private readonly WordPressImportPreview $preview,
    ) {}

    /**
     * Only for a complete, freshly assessed group under the import lock.
     *
     * @param array<int, WordPressRegistration> $others
     */
    public function consolidate(WordPressRegistration $primary, string $status, array $others): int
    {
        if (!$this->automatic($primary, $status)) {
            foreach ($others as $registration) {
                $registration->update(['reason' => $primary->reason]);
            }

            return 0;
        }
        $payer = User::query()->with('person')->findOrFail($primary->payer_user_id);
        $member = $payer->person;
        foreach ($others as $registration) {
            $row = $registration->source_data;
            if (!$member || $row->option_id !== 4 || Str::lower($row->email) !== Str::lower($payer->email)
                || Str::lower($row->first_name) !== Str::lower($member->first_name)
                || Str::lower($row->last_name) !== Str::lower($member->last_name)) {
                throw ValidationException::withMessages(['file' => 'The member changed. Preview the export again.']);
            }
            $this->link($registration, $payer, $member, 'confirmed');
        }

        return count($others) + 1;
    }

    /** Called under the import lock, with the freshly recomputed assessment. */
    public function automatic(WordPressRegistration $registration, string $status): bool
    {
        $row = $registration->source_data;
        if ($status === 'unchanged') {
            $purchase = Purchase::query()
                ->where('checkout_token', 'wordpress-registration-' . $row->id)
                ->where('billing_origin', 'wordpress')
                ->lockForUpdate()
                ->first();
            if ($purchase) {
                $this->associate($registration, $purchase, 'confirmed');

                return true;
            }
        }
        if (!in_array($status, ['matched', 'new'], true)) {
            return false;
        }
        if (!$row->subscription) {
            $registration->update(['reason' => 'A paid registration has no subscription. Verify billing history.']);

            return false;
        }
        $payer = $this->payer($row);
        if (($status === 'matched') !== (bool) $payer) {
            throw ValidationException::withMessages(['file' => 'The payer changed. Preview the export again.']);
        }
        if ($payer && (!$payer->person || $this->hasMembership($payer->person->id)
            || !$this->matches($payer->person, $row))) {
            $registration->update(['reason' => 'Check the existing profile and memberships before linking.']);

            return false;
        }
        $payer ??= $this->createPayer($row);
        $this->link($registration, $payer, $payer->person()->firstOrFail(), 'confirmed');

        return true;
    }

    /**
     * @param array<string, mixed> $decision
     *
     * @return string|null identity discrepancy to acknowledge or include in the review audit
     */
    public function reviewed(WordPressRegistration $registration, array $decision): ?string
    {
        $row = $registration->source_data;
        $paymentIds = array_map('strtolower', array_column($row->payments, 'id'));
        if ($row->source_conflict || !in_array($row->option_id, [4, 5], true)
            || count(array_unique($paymentIds)) !== count($paymentIds)
            || $row->subscription?->status !== 'active' || $row->price === '0.00'
            || $row->subscription->amount !== $row->price
            || !array_any($row->payments, fn ($payment) => $payment->status === 'paid')
            || array_any($row->payments, fn ($payment) => $payment->amount !== $row->price)) {
            throw ValidationException::withMessages(['action' => 'Verify the source and billing terms before linking.']);
        }

        if (in_array($decision['action'], ['paid_for_adult', 'same_person'], true)) {
            $payer = $this->payer($row);
            if (!$payer || !$payer->person) {
                throw ValidationException::withMessages(['rows' => 'Select the payer’s own membership first.']);
            }
            $warning = null;
            if ($decision['action'] === 'same_person') {
                $member = $payer->person;
                $warning = $this->samePersonWarning($member, $row);
                if ($warning && empty($decision['acknowledged'])) {
                    return $warning;
                }
            } else {
                $member = $this->separateAdult($payer, $row);
            }
            $this->link($registration, $payer, $member, 'resolved');

            return $warning;
        }

        $child = $row->option_id === 5;
        $identity = $row;
        if ($child) {
            if (empty($decision['guardian_first_name']) || empty($decision['guardian_last_name'])
                || empty($decision['child'])) {
                throw ValidationException::withMessages(['child' => 'Confirm the guardian name and child selection.']);
            }
            $identity = (object) [
                'first_name' => $decision['guardian_first_name'],
                'last_name' => $decision['guardian_last_name'],
                'email' => $row->email,
            ];
        }
        $payer = $this->payer($row) ?? $this->createPayer($identity);
        $adult = $payer->person;
        if (!$adult || !$this->matches($adult, $identity)) {
            throw ValidationException::withMessages(['action' => 'The payer identity conflicts with the existing profile.']);
        }
        $member = $child ? $this->child($adult, $row, $decision['child']) : $adult;
        $this->link($registration, $payer, $member, 'resolved');

        return null;
    }

    private function samePersonWarning(Person $person, stdClass $row): ?string
    {
        if ($row->option_id !== 4) {
            throw ValidationException::withMessages(['rows' => 'Verify the child and guardian separately.']);
        }

        $history = WordPressRegistration::query()
            ->where('person_id', $person->id)
            ->whereNotNull('purchase_id')
            ->lockForUpdate()
            ->get()
            ->map(fn ($registration) => $registration->source_data)
            ->all();
        if (!$history || $this->preview->paidPeriodsOverlap([...$history, $row])) {
            throw ValidationException::withMessages([
                'rows' => "Check the payer’s linked subscriptions and paid periods for #{$row->id}.",
            ]);
        }

        $issues = [];
        $first = Str::lower(Str::squish($person->first_name));
        $other = Str::lower(Str::squish($row->first_name));
        if (Str::lower($person->last_name) !== Str::lower($row->last_name)
            || ($first !== $other && !str_starts_with($first, $other . ' ') && !str_starts_with($other, $first . ' '))) {
            $issues[] = 'the name differs';
        }
        if (isset($row->birthdate)) {
            $birthdate = Carbon::parse($row->birthdate);
            if ($person->birthdate && $person->birthdate->toDateString() !== $row->birthdate) {
                $issues[] = 'the birthdate differs';
            }
            if ($birthdate->addYears(18)->gt($row->created_at)) {
                $issues[] = 'the recorded age was under 18 at registration';
            }
        }

        return $issues ? "Registration #{$row->id}: " . implode(' and ', $issues) . '.' : null;
    }

    private function separateAdult(User $payer, stdClass $row): Person
    {
        if ($row->option_id !== 4 || (isset($row->birthdate)
            && Carbon::parse($row->birthdate)->addYears(18)->gt($row->created_at))) {
            throw ValidationException::withMessages(['rows' => 'A separate adult profile requires a verified adult.']);
        }

        $memberIds = Purchase::query()->where('buyer_user_id', $payer->id)->select('person_id');
        $exists = Person::query()
            ->whereIn('id', $memberIds)
            ->where(DB::raw('LOWER(first_name)'), Str::lower($row->first_name))
            ->where(DB::raw('LOWER(last_name)'), Str::lower($row->last_name))
            ->exists();
        if ($exists || ($payer->person && $this->matches($payer->person, $row))) {
            throw ValidationException::withMessages(['rows' => 'This payer already has a member with that name.']);
        }

        $member = new Person([
            'first_name' => $row->first_name,
            'last_name' => $row->last_name,
            'type' => 'member',
        ]);
        $member->birthdate = $row->birthdate ?? null;
        $member->saveQuietly();

        return $member;
    }

    private function child(Person $adult, stdClass $row, string $choice): Person
    {
        $children = $adult->children()->lockForUpdate()->get();
        if ($choice !== 'new') {
            $child = $children->firstWhere('id', $choice);
            if (!$child || $child->type !== 'child' || $child->identity_review_status !== 'clear'
                || !$this->matches($child, $row)) {
                throw ValidationException::withMessages(['child' => 'Choose a matching child of this guardian.']);
            }

            return $child;
        }
        if (!isset($row->birthdate) || $children->contains(fn (Person $person) => $this->matches($person, $row))) {
            throw ValidationException::withMessages(['child' => 'Check the birthdate and existing children first.']);
        }
        $child = new Person([
            'first_name' => $row->first_name,
            'last_name' => $row->last_name,
            'type' => 'child',
        ]);
        $child->birthdate = $row->birthdate;
        $child->saveQuietly();
        $adult->children()->attach($child);

        return $child;
    }

    private function hasMembership(string $personId): bool
    {
        return Purchase::query()->where('person_id', $personId)->where('kind', PlanKind::Recurring)->exists();
    }

    private function payer(stdClass $row): ?User
    {
        $email = Str::lower($row->email);
        $users = User::query()->where(DB::raw('LOWER(email)'), $email)->lockForUpdate()->get();
        $people = Person::query()
            ->where(DB::raw('LOWER(email)'), $email)
            ->orWhere(DB::raw('LOWER(provisional_email)'), $email)
            ->lockForUpdate()
            ->get();
        $user = $users->first();
        $person = $people->first();
        if ($users->count() !== $people->count() || $users->count() > 1 || ($user && (!$person
            || $person->id !== $user->person_id || $person->type === 'child' || $person->identity_review_status !== 'clear'
            || Str::lower((string) $person->email) !== $email))) {
            throw ValidationException::withMessages(['file' => 'Resolve the conflicting payer profiles before linking.']);
        }

        return $user?->setRelation('person', $person);
    }

    private function matches(Person $person, stdClass $row): bool
    {
        return Str::lower($person->first_name) === Str::lower($row->first_name)
            && Str::lower($person->last_name) === Str::lower($row->last_name)
            && (!$person->birthdate || !isset($row->birthdate) || $person->birthdate->toDateString() === $row->birthdate);
    }

    private function createPayer(stdClass $row): User
    {
        $person = new Person([
            'first_name' => $row->first_name,
            'last_name' => $row->last_name,
            'email' => Str::lower($row->email),
            'type' => 'member',
        ]);
        $person->birthdate = $row->birthdate ?? null;
        $person->phone_number = $row->phone ?? null;
        $person->saveQuietly();
        $user = new User(['email' => $person->email, 'password' => Str::random(48)]);
        $user->person()->associate($person);
        $user->saveQuietly();

        return $user;
    }

    private function link(WordPressRegistration $registration, User $payer, Person $member, string $status): void
    {
        $row = $registration->source_data;
        $token = 'wordpress-registration-' . $row->id;
        $customer = BillingCustomer::query()->where('provider_customer_id', $row->customer_id)->lockForUpdate()->first();
        if (($customer && ($customer->payer_user_id !== $payer->id || $customer->billing_origin !== 'wordpress'))
            || Purchase::query()->where('checkout_token', $token)->exists()
            || BillingSubscription::query()->where('provider_subscription_id', $row->subscription->id)->exists()
            || PaymentReference::query()
                ->where('provider', 'mollie')
                ->whereIn('provider_resource_id', array_column($row->payments, 'id'))
                ->exists()) {
            throw ValidationException::withMessages(['file' => 'A billing reference is already linked. Check ownership.']);
        }
        $customer ??= BillingCustomer::query()->create([
            'payer_user_id' => $payer->id,
            'provider_customer_id' => $row->customer_id,
            'billing_origin' => 'wordpress',
        ]);
        $plan = Plan::query()->firstOrCreate([
            'name' => $row->plan,
            'audience' => $row->option_id === 5 ? Audience::Child : Audience::Adult,
            'kind' => PlanKind::Recurring,
            'price' => $row->price,
            'currency' => $row->currency,
            'billing_interval' => $row->interval,
            'active' => false,
        ]);
        $purchase = new Purchase([
            'buyer_user_id' => $payer->id,
            'person_id' => $member->id,
            'plan_id' => $plan->id,
            'checkout_token' => $token,
            'plan_name' => $row->plan,
            'kind' => PlanKind::Recurring,
            'price' => $row->price,
            'currency' => $row->currency,
            'billing_interval' => $row->interval,
            'billing_origin' => 'wordpress',
            'status' => array_any($row->payments, fn ($payment) => $payment->status === 'paid')
                ? 'paid' : 'requires_review',
        ]);
        $purchase->setCreatedAt($row->created_at)->saveQuietly();
        $subscription = new BillingSubscription([
            'purchase_id' => $purchase->id,
            'billing_customer_id' => $customer->id,
            'provider_subscription_id' => $row->subscription->id,
            'status' => $row->subscription->status,
            'billing_owner' => 'wordpress',
            'billing_origin' => 'wordpress',
            'provider_amount' => $row->subscription->amount,
            'provider_currency' => $row->currency,
            'provider_interval' => $row->interval,
        ]);
        $subscription->setCreatedAt($row->subscription->created_at)->saveQuietly();
        foreach ($row->payments as $payment) {
            $reference = new PaymentReference([
                'purchase_id' => $purchase->id,
                'billing_subscription_id' => $subscription->id,
                'provider' => 'mollie',
                'resource_type' => str_starts_with($payment->id, 'ord_') ? 'order' : 'payment',
                'provider_resource_id' => $payment->id,
                'status' => $payment->status,
            ]);
            $reference->setCreatedAt($payment->created_at)->saveQuietly();
            $this->recordPeriod($purchase, $reference, $payment);
        }
        $this->associate($registration, $purchase, $status);
    }

    /** The export only dates the attempt. Estimated periods never authorize training. */
    private function recordPeriod(Purchase $purchase, PaymentReference $reference, stdClass $payment): void
    {
        $hold = match ($payment->status) {
            'refunded', 'charged_back' => $payment->status,
            'paid', 'open', 'authorized', 'pending' => 'pending_verification',
            default => null,
        };
        if ($hold === null) {
            return;
        }
        $starts = Carbon::parse($payment->created_at);
        AccessGrant::query()->create([
            'purchase_id' => $purchase->id,
            'person_id' => $purchase->person_id,
            'payment_reference_id' => $reference->id,
            'kind' => $purchase->kind,
            'access_hold' => $hold,
            'starts_at' => $starts,
            'ends_at' => $this->access->periodEnd($starts, $purchase)->utc(),
        ]);
    }

    private function associate(WordPressRegistration $registration, Purchase $purchase, string $status): void
    {
        $registration->payer_user_id = $purchase->buyer_user_id;
        $registration->person_id = $purchase->person_id;
        $registration->purchase_id = $purchase->id;
        $registration->status = $status;
        $registration->save();
    }
}
