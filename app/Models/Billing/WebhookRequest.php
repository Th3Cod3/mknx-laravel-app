<?php

namespace App\Models\Billing;

use App\Enums\Billing\WebhookStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class WebhookRequest extends Model
{
    use HasUuids;

    protected $hidden = ['ip_address', 'resource_id', 'provider_event_id'];

    protected function casts(): array
    {
        return [
            'processing_status' => WebhookStatus::class,
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
