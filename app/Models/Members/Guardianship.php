<?php

namespace App\Models\Members;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

class Guardianship extends Pivot
{
    use HasUuids;

    protected $table = 'guardianships';
}
