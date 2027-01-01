<?php

namespace App\Models\Memberships;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Checkout extends Model
{
    use HasUuids;

    protected $fillable = [
        'buyer_user_id',
        'plan_id',
        'checkout_token',
        'submission_signature',
    ];

    protected $hidden = ['checkout_token', 'submission_signature'];

    /** @return HasMany<Purchase, $this> */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class)->orderBy('checkout_position');
    }

    /** @param list<array{id: string}|array{id?: null, first_name: string, last_name: string, email?: string|null}> $children */
    public static function submissionSignature(string $terms, array $children): string
    {
        $recipients = [];
        foreach ($children as $child) {
            $recipients[] = $child['id'] ?? [$child['first_name'], $child['last_name'], $child['email'] ?? null];
        }

        return hash_hmac('sha256', json_encode([$terms, $recipients], JSON_THROW_ON_ERROR), app('encrypter')->getKey());
    }
}
