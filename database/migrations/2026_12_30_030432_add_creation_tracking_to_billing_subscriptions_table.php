<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('billing_subscriptions', function (Blueprint $table): void {
            $table->string('creation_status')->nullable();
            $table->date('creation_start_date')->nullable();
            $table->timestamp('creation_started_at')->nullable();
            $table->unsignedInteger('creation_attempts')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->json('errors')->nullable();
            $table->index(['creation_status', 'next_retry_at'], 'subscription_creation_due');
        });
    }

    public function down(): void
    {
        Schema::table('billing_subscriptions', function (Blueprint $table): void {
            $table->dropIndex('subscription_creation_due');
            $table->dropColumn([
                'creation_status',
                'creation_start_date',
                'creation_started_at',
                'creation_attempts',
                'last_attempt_at',
                'next_retry_at',
                'errors',
            ]);
        });
    }
};
