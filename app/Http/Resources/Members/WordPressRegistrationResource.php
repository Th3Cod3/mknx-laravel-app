<?php

namespace App\Http\Resources\Members;

use App\Models\Members\WordPressRegistration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WordPressRegistration
 */
class WordPressRegistrationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $row = $this->source_data;

        return [
            'id' => $this->id,
            'registration_id' => $this->registration_id,
            'status' => $this->status,
            'revision' => $this->revision,
            'reason' => $this->reason,
            'name' => $row->first_name . ' ' . $row->last_name,
            'email' => $row->email,
            'membership' => match ($row->option_id) {
                4 => 'Adult',
                5 => 'Child',
                default => 'Unknown',
            },
            'subscription' => $row->subscription->status ?? 'none',
            'payment_count' => count($row->payments),
            'paid_count' => count(array_filter($row->payments, fn ($payment) => $payment->status === 'paid')),
            'record' => $this->when($request->routeIs('wordpress-import.details'), $row),
        ];
    }
}
