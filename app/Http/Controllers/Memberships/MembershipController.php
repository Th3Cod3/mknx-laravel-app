<?php

namespace App\Http\Controllers\Memberships;

use App\Enums\Memberships\Audience;
use App\Enums\Memberships\PlanKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\Memberships\PlanResource;
use App\Models\Memberships\Plan;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as Http;

class MembershipController extends Controller
{
    public function index(Request $request): Response
    {
        $category = $request->query('category');

        if ($category === null) {
            return Inertia::render('memberships/Membership');
        }

        abort_unless(in_array($category, [PlanKind::StampCard->value, 'subscription', 'kids'], true), Http::HTTP_NOT_FOUND);

        $plans = Plan::query()->where('active', true)->orderBy('price');

        if ($category === 'kids') {
            $plans->where('audience', Audience::Child);
        } else {
            $plans->where('audience', '!=', Audience::Child)
                ->whereIn('kind', $category === PlanKind::StampCard->value
                    ? [PlanKind::StampCard]
                    : [PlanKind::Recurring, PlanKind::Fixed]);
        }

        return Inertia::render('memberships/MembershipOptions', [
            'category' => $category,
            'plans' => PlanResource::collection($plans->get()),
        ]);
    }
}
