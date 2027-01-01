<?php

namespace App\Http\Controllers\Billing;

use App\Enums\Memberships\PlanKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\Billing\PaymentPurchaseResource;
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
    public function pay(Purchase $purchase): InertiaResponse|RedirectResponse
    {
        $user = requiredAuthUser();
        abort_unless($purchase->buyer_user_id === $user->id, Response::HTTP_FORBIDDEN);

        if ($purchase->status === 'paid') {
            return redirect()->route('checkout.return', $purchase);
        }
        if ($purchase->status !== 'pending') {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'This checkout is closed.']);

            return redirect()->route('dashboard');
        }

        $purchase->load('person:id,first_name,last_name');

        return Inertia::render('billing/Payment', [
            'purchase' => new PaymentPurchaseResource($purchase),
        ]);
    }

    public function begin(Purchase $purchase, MollieCheckoutService $mollie): SymfonyResponse
    {
        $user = requiredAuthUser();
        abort_unless($purchase->buyer_user_id === $user->id, Response::HTTP_FORBIDDEN);
        abort_unless($purchase->status === 'pending', Response::HTTP_CONFLICT);

        return Inertia::location($mollie->start($purchase));
    }

    public function cancel(Purchase $purchase, CheckoutLifecycle $checkoutLifecycle): RedirectResponse
    {
        abort_unless($purchase->buyer_user_id === requiredAuthUser()->id, Response::HTTP_FORBIDDEN);
        abort_unless($purchase->kind === PlanKind::Recurring && $purchase->status === 'pending', Response::HTTP_CONFLICT);

        $checkoutLifecycle->cancel($purchase);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Checkout canceled. You can choose a new plan.']);

        return redirect()->route('membership');
    }

    public function complete(Purchase $purchase, MollieCheckoutService $mollie): RedirectResponse
    {
        $user = requiredAuthUser();
        abort_unless($purchase->buyer_user_id === $user->id, Response::HTTP_FORBIDDEN);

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

        if (!in_array($purchase->status, ['pending', 'paid'], true)) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'This checkout is closed.']);

            return redirect()->route('dashboard');
        }

        Inertia::flash('toast', [
            'type' => $purchase->status === 'paid' ? 'success' : 'info',
            'message' => $purchase->status === 'paid' ? 'Purchase confirmed.' : 'Payment has not been confirmed yet.',
        ]);

        return redirect()->route('dashboard');
    }
}
