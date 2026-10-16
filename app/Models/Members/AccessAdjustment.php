<?php

namespace App\Models\Members;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccessAdjustment extends Model
{
    use HasUuids;

    protected $fillable = [
        'access_grant_id',
        'staff_user_id',
        'visit_delta',
        'new_ends_at',
        'reason',
    ];

    /** @return BelongsTo<AccessGrant, $this> */
    public function grant(): BelongsTo
    {
        return $this->belongsTo(AccessGrant::class, 'access_grant_id');
    }

    protected function casts(): array
    {
        return [
            'new_ends_at' => 'datetime',
        ];
    }
}
