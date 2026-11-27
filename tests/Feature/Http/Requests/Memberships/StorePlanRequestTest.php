<?php

namespace Tests\Feature\Http\Requests\Memberships;

use App\Enums\Billing\Currency;
use App\Enums\Memberships\Audience;
use App\Enums\Memberships\PlanKind;
use App\Http\Requests\Memberships\StorePlanRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class StorePlanRequestTest extends TestCase
{
    public function test_validated_data_uses_typed_values_and_preserves_decimal_prices(): void
    {
        $request = StorePlanRequest::create('/staff/plans', 'POST', [
            'name' => 'Stamp card',
            'kind' => 'stamp_card',
            'audience' => 'adult',
            'currency' => 'EUR',
            'price' => '12.30',
            'duration_days' => '90',
            'visits' => '3',
            'weekly_limit' => null,
            'active' => '0',
        ]);

        $validated = Validator::make($request->all(), $request->rules())->validated();

        $this->assertSame(PlanKind::StampCard, $validated['kind']);
        $this->assertSame(Audience::Adult, $validated['audience']);
        $this->assertSame(Currency::EUR, $validated['currency']);
        $this->assertSame('12.30', $validated['price']);
        $this->assertSame(90, $validated['duration_days']);
        $this->assertSame(3, $validated['visits']);
        $this->assertNull($validated['weekly_limit']);
        $this->assertFalse($validated['active']);
    }
}
