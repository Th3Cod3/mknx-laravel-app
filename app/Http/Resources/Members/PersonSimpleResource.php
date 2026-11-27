<?php

namespace App\Http\Resources\Members;

use App\Models\Members\Person;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Person
 */
class PersonSimpleResource extends JsonResource
{
    public static $wrap;

    /**
     * @return array{
     *     id: string,
     *     first_name: string,
     *     last_name: string,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
        ];
    }
}
