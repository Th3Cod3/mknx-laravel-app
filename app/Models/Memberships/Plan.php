<?php

namespace App\Models\Memberships;

use App\Enums\Billing\Currency;
use App\Enums\Memberships\Audience;
use App\Enums\Memberships\PlanKind;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Plan extends Model
{
    use HasUuids;
    use LogsActivity;

    protected $fillable = [
        'name',
        'description',
        'terms',
        'kind',
        'audience',
        'price',
        'currency',
        'billing_interval',
        'duration_days',
        'visits',
        'weekly_limit',
        'active',
    ];

    public function termsSignature(): string
    {
        $terms = $this->only([
            'id',
            'kind',
            'audience',
            'price',
            'currency',
            'billing_interval',
            'duration_days',
            'visits',
            'weekly_limit',
            'terms',
        ]);

        return hash_hmac('sha256', json_encode($terms, JSON_THROW_ON_ERROR), app('encrypter')->getKey());
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'price' => 'decimal:2',
            'kind' => PlanKind::class,
            'audience' => Audience::class,
            'currency' => Currency::class,
        ];
    }
}
