<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('billing_subscriptions', function (Blueprint $table): void {
            $table->decimal('provider_amount', 10, 2)->nullable();
            $table->char('provider_currency', 3)->nullable();
            $table->string('provider_interval')->nullable();
            $table->date('provider_next_payment_date')->nullable();
            $table->timestamp('provider_synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('billing_subscriptions', function (Blueprint $table): void {
            $table->dropColumn([
                'provider_amount',
                'provider_currency',
                'provider_interval',
                'provider_next_payment_date',
                'provider_synced_at',
            ]);
        });
    }
};
