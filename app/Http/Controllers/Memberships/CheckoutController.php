<?php

namespace App\Http\Controllers\Memberships;

use App\Enums\Memberships\Audience;
use App\Enums\Memberships\PlanKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Memberships\CheckoutRequest;
use App\Http\Requests\Memberships\SelectPlanRequest;
use App\Http\Resources\Members\CheckoutChildResource;
use App\Http\Resources\Memberships\PlanResource;
use App\Models\Members\Person;
use App\Models\Memberships\Checkout;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Services\Billing\CheckoutLifecycle;
use App\Services\Billing\MollieCheckoutService;
use App\Services\Posts\PostBodyHtml;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class CheckoutController extends Controller
{
    public function start(SelectPlanRequest $request): RedirectResponse
    {
        $plan = Plan::query()
            ->where('active', true)
            ->where('id', $request->validated('plan_id'))
            ->firstOrFail();
        $checkoutUrl = route('checkout.create', ['plan_id' => $plan->id]);

        if ($request->user()) {
            return redirect()->to($checkoutUrl);
        }

        $request->session()
            ->put('url.intended', $checkoutUrl);

        return redirect()->route('register');
    }

    public function create(SelectPlanRequest $request): Response
    {
        $plan = Plan::query()
            ->where('active', true)
            ->where('id', $request->validated('plan_id'))
            ->firstOrFail();
        $user = requiredAuthUser()->refresh();
        $guardian = $user->person;
        $children = $guardian?->children()
            ->get([
                'people.id',
                'people.first_name',
                'people.last_name',
                'people.email',
            ]) ?? [];

        return Inertia::render('memberships/Checkout', [
            'plan' => new PlanResource($plan),
            'termsHtml' => filled($plan->terms) ? PostBodyHtml::render($plan->terms, markdown: true) : null,
            'guardian' => [
                'name' => $guardian->name ?? '',
                'email' => $user->email,
            ],
            'children' => CheckoutChildResource::collection($children),
            'checkoutToken' => (string) Str::uuid(),
            'termsSignature' => $plan->termsSignature(),
        ]);
    }

    public function store(CheckoutRequest $request, MollieCheckoutService $mollie, CheckoutLifecycle $checkoutLifecycle): HttpResponse
    {
        $data = $request->validated();
        $buyer = requiredAuthUser()->refresh();
        $guardian = $buyer->person;
        if (!$guardian) {
            throw ValidationException::withMessages(['member' => 'Complete your member details in profile settings before checkout.']);
        }

        $result = DB::transaction(function () use ($buyer, $guardian, $data, $checkoutLifecycle): Checkout|Purchase {
            $plan = Plan::query()
                ->where('active', true)
                ->where('id', $data['plan_id'])
                ->sharedLock()
                ->firstOrFail();
            if (!hash_equals($plan->termsSignature(), $data['terms_signature'])
                || ($plan->audience === Audience::Child) !== isset($data['children'])) {
                throw ValidationException::withMessages([
                    'terms_signature' => 'This plan has changed. Review the updated price and terms and accept them again.',
                ]);
            }

            $childIds = array_map('strtolower', array_filter(array_column($data['children'] ?? [], 'id')));
            if ($plan->kind === PlanKind::Recurring && count($childIds) !== count(array_unique($childIds))) {
                throw ValidationException::withMessages(['children' => 'Select each child only once.']);
            }

            Person::query()
                ->whereKey([$guardian->id, ...$childIds])
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);
            $signature = Checkout::submissionSignature($data['terms_signature'], $data['children'] ?? []);
            $checkout = Checkout::query()
                ->where('buyer_user_id', $buyer->id)
                ->where('checkout_token', $data['checkout_token'])
                ->first();
            if ($checkout) {
                if ($checkout->plan_id !== $plan->id || !hash_equals($checkout->submission_signature, $signature)) {
                    throw ValidationException::withMessages(['plan_id' => 'This checkout already has a different selection. Start a new checkout.']);
                }

                return $checkout;
            }

            $checkout = Checkout::create([
                'buyer_user_id' => $buyer->id,
                'plan_id' => $plan->id,
                'checkout_token' => $data['checkout_token'],
                'submission_signature' => $signature,
            ]);

            if ($plan->audience === Audience::Child) {
                $recipients = [];
                foreach ($data['children'] ?? [] as $child) {
                    if (isset($child['id'])) {
                        $recipients[] = $guardian->children()
                            ->where('people.id', $child['id'])
                            ->firstOrFail();

                        continue;
                    }
                    $email = isset($child['email']) ? Str::lower($child['email']) : null;
                    $duplicate = $email && Person::query()
                        ->where('email', $email)
                        ->exists();
                    $person = Person::create([
                        'first_name' => $child['first_name'],
                        'last_name' => $child['last_name'],
                        'email' => $email,
                        'type' => 'child',
                        'identity_review_status' => $duplicate ? 'pending' : 'clear',
                        'provisional_email' => $duplicate ? 'pending-' . Str::uuid() . '@invalid.local' : null,
                    ]);
                    $guardian->children()
                        ->attach($person);
                    $recipients[] = $person;
                }
            } else {
                $recipients = [$guardian];
                if ($plan->audience === Audience::Adult && $guardian->type === 'child') {
                    throw ValidationException::withMessages(['plan_id' => 'This membership or stamp card is for adults.']);
                }
            }

            foreach ($recipients as $index => $person) {
                $conflict = $checkoutLifecycle->membershipConflict($person, $plan->kind);
                if ($conflict !== null) {
                    $message = $plan->audience === Audience::Child ? $person->first_name . ': ' . $conflict : $conflict;

                    throw ValidationException::withMessages(['plan_id' => $message]);
                }

                if ($plan->kind === PlanKind::Recurring) {
                    $pending = $checkoutLifecycle->resumeRecurring($person, $buyer->id, $plan);
                    if ($pending) {
                        if (count($recipients) === 1) {
                            return $pending;
                        }

                        continue;
                    }
                }
                Purchase::create([
                    'checkout_id' => $checkout->id,
                    'checkout_position' => $index,
                    'buyer_user_id' => $buyer->id,
                    'person_id' => $person->id,
                    'plan_id' => $plan->id,
                    'checkout_token' => $checkout->id . '-' . $index,
                    'plan_name' => $plan->name,
                    'terms' => $plan->terms,
                    'terms_accepted_at' => now(),
                    'kind' => $plan->kind,
                    'price' => $plan->price,
                    'currency' => $plan->currency,
                    'billing_interval' => $plan->billing_interval,
                    'duration_days' => $plan->duration_days,
                    'visits' => $plan->visits,
                    'weekly_limit' => $plan->weekly_limit,
                ]);
            }

            return $checkout;
        });

        if ($result instanceof Purchase) {
            return Inertia::location($mollie->start($result));
        }

        $recipientCount = isset($data['children']) ? count($data['children']) : 1;

        return $this->continueToPayment($result, $recipientCount, $mollie);
    }

    private function continueToPayment(
        Checkout $checkout,
        int $recipientCount,
        MollieCheckoutService $mollie,
    ): HttpResponse {
        $purchases = $checkout->purchases()
            ->where('buyer_user_id', $checkout->buyer_user_id)
            ->get();
        // Resumed purchases stay with their original checkout, including on submission retries.
        if ($purchases->count() < $recipientCount) {
            return redirect()->route('dashboard');
        }

        $purchase = $purchases->firstWhere('status', 'pending') ?? $purchases->firstWhere('status', 'paid');
        if (!$purchase) {
            throw ValidationException::withMessages(['plan_id' => 'This checkout has closed. Select your plan again.']);
        }

        if ($purchase->status === 'paid') {
            return redirect()->route('checkout.return', [$checkout, $purchase]);
        }
        if ($purchases->count() > 1) {
            return redirect()->route('checkout.pay', [$checkout, $purchase]);
        }

        return Inertia::location($mollie->start($purchase));
    }
}
