<?php

namespace App\Http\Controllers\Members;

use App\Http\Controllers\Controller;
use App\Http\Resources\Members\DashboardPaymentResource;
use App\Models\Memberships\Purchase;
use Inertia\Inertia;
use Inertia\Response;

class MemberDashboardController extends Controller
{
    public function index(): Response
    {
        $pendingPayments = Purchase::query()
            ->where('buyer_user_id', requiredAuthUser()->id)
            ->where('status', 'pending')
            ->whereNotNull('checkout_id')
            ->with(['person:id,first_name,last_name', 'checkout:id,buyer_user_id'])
            ->latest()
            ->orderByDesc('id')
            ->get([
                'id',
                'checkout_id',
                'buyer_user_id',
                'person_id',
                'plan_name',
                'price',
                'currency',
            ]);

        return Inertia::render('members/Dashboard', [
            'pendingPayments' => DashboardPaymentResource::collection($pendingPayments),
        ]);
    }
}
