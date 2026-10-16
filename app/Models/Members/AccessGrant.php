<?php

namespace App\Models\Members;

use App\Enums\Memberships\PlanKind;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccessGrant extends Model
{
    use HasUuids;

    protected $fillable = [
        'person_id',
        'purchase_id',
        'payment_reference_id',
        'kind',
        'remaining_visits',
        'weekly_limit',
        'starts_at',
        'ends_at',
    ];

    protected $appends = ['kind_label'];

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return Attribute<string, never> */
    protected function kindLabel(): Attribute
    {
        return Attribute::get(fn (): string => $this->kind->label());
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'kind' => PlanKind::class,
        ];
    }
}
