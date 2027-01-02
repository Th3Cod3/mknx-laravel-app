<?php

namespace App\Models\Members;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WordPressRegistration extends Model
{
    use HasUuids;

    protected $table = 'wordpress_registrations';

    protected $hidden = ['source_data', 'notes'];

    protected $fillable = [
        'imported_by',
        'registration_id',
        'source_data',
        'status',
        'reason',
    ];

    /**
     * Serialize imports and staff decisions while checking identities across registrations.
     *
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @return T
     */
    public static function transaction(Closure $operation): mixed
    {
        try {
            return Cache::lock('wordpress-registration-writes', 300)
                ->block(2, fn () => DB::transaction($operation, 3));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['file' => 'Another migration is in progress. Try again shortly.']);
        }
    }

    protected function casts(): array
    {
        return [
            'source_data' => 'encrypted:object',
            'notes' => 'encrypted',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
