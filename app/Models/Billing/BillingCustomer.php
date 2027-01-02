<?php

namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class BillingCustomer extends Model
{
    use HasUuids;

    protected $fillable = [
        'payer_user_id',
        'provider_customer_id',
        'billing_origin',
    ];
}
