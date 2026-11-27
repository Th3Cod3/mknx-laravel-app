<?php

namespace App\Http\Controllers\Memberships;

use App\Enums\Billing\Currency;
use App\Enums\Memberships\Audience;
use App\Enums\Memberships\PlanKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Memberships\StorePlanRequest;
use App\Http\Resources\Memberships\PlanResource;
use App\Models\Memberships\Plan;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
{
    public function index(): Response
    {
        abort_unless(requiredAuthUser()->can('plan.list'), 403);

        return Inertia::render('memberships/Plans', [
            'plans' => PlanResource::collection(Plan::query()->latest()->get()),
            'kinds' => PlanKind::getAsArray(),
            'audiences' => Audience::getAsArray(),
            'currencies' => Currency::getAsArray(),
        ]);
    }

    public function store(StorePlanRequest $request): RedirectResponse
    {
        abort_unless(requiredAuthUser()->can('plan.create'), 403);
        $plan = Plan::create($request->validated());
        $label = $plan->kind === PlanKind::StampCard ? 'Stamp card' : 'Membership';

        return back()->with('success', $label . ' created.');
    }

    public function update(StorePlanRequest $request, Plan $plan): RedirectResponse
    {
        abort_unless(requiredAuthUser()->can('plan.update'), 403);
        $plan->update($request->validated());
        $label = $plan->kind === PlanKind::StampCard ? 'Stamp card' : 'Membership';

        return back()->with('success', $label . ' updated.');
    }
}
