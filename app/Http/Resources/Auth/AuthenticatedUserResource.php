<?php

namespace App\Http\Resources\Auth;

use App\Http\Resources\Members\PersonSimpleResource;
use App\Models\Members\Person;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;

/**
 * @mixin User
 */
class AuthenticatedUserResource extends JsonResource
{
    public static $wrap;

    /**
     * @return array{
     *     id: string,
     *     name: string,
     *     email: string,
     *     email_verified_at: string|null,
     *     person: PersonSimpleResource|MissingValue|null,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->relationLoaded('person') ? $this->name : '',
            'email' => $this->email,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'person' => $this->whenLoaded(
                'person',
                fn (Person $person): PersonSimpleResource => new PersonSimpleResource($person),
            ),
        ];
    }
}
