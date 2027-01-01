<?php

namespace App\Http\Resources\Members;

use App\Models\Members\Person;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Person
 */
class CheckoutChildResource extends JsonResource
{
    /** @return array{id: string, name: string, first_name: string, last_name: string, email: string|null} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
        ];
    }
}
