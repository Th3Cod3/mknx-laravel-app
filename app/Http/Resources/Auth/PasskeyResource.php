<?php

namespace App\Http\Resources\Auth;

use App\Models\Auth\Passkey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Passkey
 */
class PasskeyResource extends JsonResource
{
    /**
     * @return array{
     *     id: int, name: string, authenticator: string|null,
     *     created_at_diff: string, last_used_at_diff: string|null
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'authenticator' => $this->authenticator,
            'created_at_diff' => $this->created_at?->diffForHumans() ?? 'Unknown',
            'last_used_at_diff' => $this->last_used_at?->diffForHumans(),
        ];
    }
}
