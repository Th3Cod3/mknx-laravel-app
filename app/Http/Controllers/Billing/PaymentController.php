<?php

namespace App\Http\Controllers\Billing;

use App\Enums\Memberships\PlanKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\Billing\PaymentPurchaseResource;
use App\Models\Memberships\Checkout;
use App\Models\Memberships\Purchase;
use App\Services\Billing\CheckoutLifecycle;
use App\Services\Billing\MollieCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Mollie\Api\Exceptions\MollieException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PaymentController extends Controller
{
    public function pay(Checkout $checkout, Purchase $purchase): InertiaResponse|RedirectResponse
    {
        $this->authorizePayment($checkout, $purchase);

        if ($purchase->status === 'paid') {
            return redirect()->route('checkout.return', [$checkout, $purchase]);
        }
        if ($purchase->status !== 'pending') {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'This checkout is closed.']);

            return redirect()->route('dashboard');
        }

        $purchase->load('person:id,first_name,last_name');

        return Inertia::render('billing/Payment', [
            'checkoutId' => $checkout->id,
            'purchase' => new PaymentPurchaseResource($purchase),
        ]);
    }

    public function begin(Checkout $checkout, Purchase $purchase, MollieCheckoutService $mollie): SymfonyResponse
    {
        $this->authorizePayment($checkout, $purchase);
        abort_unless($purchase->status === 'pending', Response::HTTP_CONFLICT);

        return Inertia::location($mollie->start($purchase));
    }

    public function cancel(Checkout $checkout, Purchase $purchase, CheckoutLifecycle $checkoutLifecycle): RedirectResponse
    {
        $this->authorizePayment($checkout, $purchase);
        abort_unless($purchase->kind === PlanKind::Recurring && $purchase->status === 'pending', Response::HTTP_CONFLICT);

        $checkoutLifecycle->cancel($purchase);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Checkout canceled. You can choose a new plan.']);

        return redirect()->route('membership');
    }

    public function complete(Checkout $checkout, Purchase $purchase, MollieCheckoutService $mollie): RedirectResponse
    {
        $this->authorizePayment($checkout, $purchase);

        if ($purchase->status === 'pending') {
            $payment = $purchase->payments()
                ->whereNotIn('status', CheckoutLifecycle::TERMINAL_FAILURES)
                ->latest()
                ->first();
            if ($payment) {
                try {
                    $mollie->sync($payment->provider_resource_id);
                } catch (MollieException) {
                    // The webhook can still confirm payment after a temporary outage.
                }
                $purchase->refresh();
            }
        }

        if ($purchase->status === 'paid') {
            return $this->continueAfterPayment($checkout);
        }

        if ($purchase->status !== 'pending') {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'This checkout is closed.']);

            return redirect()->route('dashboard');
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => 'Payment has not been confirmed yet.']);

        return redirect()->route('dashboard');
    }

    private function continueAfterPayment(Checkout $checkout): RedirectResponse
    {
        $next = $checkout->purchases()
            ->where('buyer_user_id', $checkout->buyer_user_id)
            ->where('status', 'pending')
            ->first();

        if ($next !== null) {
            return redirect()->route('checkout.pay', [$checkout, $next]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Purchase confirmed.']);

        return redirect()->route('dashboard');
    }

    /**
     * Scoped route binding rejects unrelated checkout and purchase IDs with 404.
     * Verify ownership of both records before exposing details or contacting Mollie.
     */
    private function authorizePayment(Checkout $checkout, Purchase $purchase): void
    {
        $buyerId = requiredAuthUser()->id;
        abort_unless($checkout->buyer_user_id === $buyerId && $purchase->buyer_user_id === $buyerId, Response::HTTP_FORBIDDEN);
        abort_unless($purchase->isLaravelCheckout(), Response::HTTP_CONFLICT);
    }
}
