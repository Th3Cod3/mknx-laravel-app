<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** Run the migrations. */
    public function up(): void
    {
        Schema::create('webhook_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('provider', 50);
            $table->string('endpoint', 100);
            $table->string('method', 10);
            $table->ipAddress('ip_address')->nullable();
            $table->string('resource_id', 100)->nullable();
            $table->string('event_type', 100)->nullable();
            $table->string('provider_event_id', 100)->nullable()->index();
            $table->string('signature_status', 30);
            $table->smallInteger('http_status')->nullable();
            $table->string('processing_status', 40);
            $table->string('failure_reason', 100)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->foreignUuid('payment_reference_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('received_at')->useCurrent()->index();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['ip_address', 'received_at']);
            $table->index(['provider', 'resource_id']);
            $table->index(['processing_status', 'received_at']);
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('webhook_requests');
    }
};
