<?php

namespace App\Models\Members;

use App\Models\Billing\BillingSubscription;
use App\Models\Memberships\Purchase;
use App\Models\User;
use Database\Factories\Members\PersonFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property-read string $name
 */
class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use HasFactory;

    use HasUuids;
    use LogsActivity;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'provisional_email',
        'type',
        'identity_review_status',
    ];

    protected $appends = ['name'];

    protected $hidden = ['birthdate', 'phone_number'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['first_name', 'last_name', 'type', 'identity_review_status'])->logOnlyDirty();
    }

    /** @return HasOne<User, $this> */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /** @return BelongsToMany<Person, $this, Guardianship> */
    public function children(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'guardianships', 'guardian_person_id', 'child_person_id')
            ->using(Guardianship::class)
            ->withTimestamps();
    }

    /** @return BelongsToMany<Person, $this, Guardianship> */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'guardianships', 'child_person_id', 'guardian_person_id')
            ->using(Guardianship::class)
            ->withTimestamps();
    }

    /** @return HasMany<AccessGrant, $this> */
    public function accessGrants(): HasMany
    {
        return $this->hasMany(AccessGrant::class);
    }

    /** @return HasManyThrough<BillingSubscription, Purchase, $this> */
    public function billingSubscriptions(): HasManyThrough
    {
        return $this->hasManyThrough(BillingSubscription::class, Purchase::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['birthdate' => 'immutable_date'];
    }

    /** @return Attribute<string, never> */
    protected function name(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name . ' ' . $this->last_name));
    }
}
