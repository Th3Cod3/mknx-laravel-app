<?php

namespace App\Http\Requests\Memberships;

use App\Enums\Billing\Currency;
use App\Enums\Memberships\Audience;
use App\Enums\Memberships\PlanKind;
use App\Services\Memberships\BillingInterval;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use jbboehr\Rensei\Parse;

class StorePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = requiredAuthUser();

        return $user->can('plan.create') || $user->can('plan.update');
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Parse::string(),
            ],
            'description' => [
                'nullable',
                'string',
                'max:1000',
                Parse::string(),
            ],
            'terms' => [
                Rule::requiredIf(fn () => $this->boolean('active')
                    && $this->input('kind') === PlanKind::Recurring->value),
                'nullable',
                'string',
                'max:5000',
                Parse::string(),
            ],
            'kind' => [
                'required',
                Rule::enum(PlanKind::class),
                Parse::enum(PlanKind::class),
            ],
            'audience' => [
                'required',
                Rule::enum(Audience::class),
                Parse::enum(Audience::class),
            ],
            'currency' => [
                'required',
                Rule::enum(Currency::class),
                Parse::enum(Currency::class),
            ],
            'price' => [
                'required',
                'numeric',
                'decimal:0,2',
                'min:0.01',
                'max:99999999.99',
            ],
            'billing_interval' => [
                Rule::requiredIf(fn () => $this->input('kind') === PlanKind::Recurring->value),
                'nullable',
                'bail',
                'string',
                static function (string $attribute, string $value, Closure $fail): void {
                    $interval = BillingInterval::parse($value);
                    if ($interval === null || ($value !== '1 year' && $interval->forMollie() !== $value)) {
                        $fail('Choose a billing interval of 1–365 days, 1–52 weeks or 1–12 months.');
                    }
                },
                Parse::string(),
            ],
            'duration_days' => [
                Rule::requiredIf(fn () => in_array(
                    $this->input('kind'),
                    [PlanKind::Fixed->value, PlanKind::StampCard->value],
                    true,
                )),
                'nullable',
                'integer',
                'min:1',
                Parse::integer(),
            ],
            'visits' => [
                Rule::requiredIf(fn () => $this->input('kind') === PlanKind::StampCard->value),
                'nullable',
                'integer',
                'min:1',
                Parse::integer(),
            ],
            'weekly_limit' => [
                'nullable',
                'integer',
                'min:1',
                Parse::integer(),
            ],
            'active' => [
                'required',
                'boolean',
                Parse::boolean(),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(match ($this->input('kind')) {
            PlanKind::Recurring->value => [
                'duration_days' => null,
                'visits' => null,
            ],
            PlanKind::Fixed->value => [
                'billing_interval' => null,
                'visits' => null,
            ],
            PlanKind::StampCard->value => [
                'billing_interval' => null,
                'weekly_limit' => null,
            ],
            default => [],
        });
        if (!$this->exists('currency')) {
            $this->merge([
                'currency' => Currency::EUR->value,
            ]);
        }
    }
}
