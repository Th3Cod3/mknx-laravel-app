<?php

namespace App\Models\Members;

use App\Enums\Memberships\PlanKind;
use App\Models\Memberships\Purchase;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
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
        'access_hold',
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

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /** @param Builder<AccessGrant> $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $now = now();

        $query->whereNull('access_hold')
            ->where('starts_at', '<=', $now)
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->where(fn ($query) => $query->whereNull('remaining_visits')->orWhere('remaining_visits', '>', 0));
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
