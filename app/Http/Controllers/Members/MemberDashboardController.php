<?php

namespace App\Http\Controllers\Members;

use App\Http\Controllers\Controller;
use App\Http\Resources\Members\AccessGrantResource;
use App\Http\Resources\Members\DashboardPaymentResource;
use App\Models\Members\AccessGrant;
use App\Models\Memberships\Purchase;
use Inertia\Inertia;
use Inertia\Response;

class MemberDashboardController extends Controller
{
    public function index(): Response
    {
        $user = requiredAuthUser();
        $person = $user->person;
        $personIds = $person ? $person->children()->pluck('people.id')->push($person->id)->all() : [];
        $access = AccessGrant::query()
            ->whereIn('person_id', $personIds)
            ->active()
            ->with(['person:id,first_name,last_name', 'purchase:id,plan_name,visits'])
            ->latest()
            ->orderByDesc('id')
            ->get();

        $pendingPayments = Purchase::query()
            ->where('buyer_user_id', $user->id)
            ->where('billing_origin', 'laravel')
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
            'access' => AccessGrantResource::collection($access),
            'pendingPayments' => DashboardPaymentResource::collection($pendingPayments),
        ]);
    }
}
