<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('checkouts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('buyer_user_id')->constrained('users');
            $table->foreignUuid('plan_id')->constrained();
            $table->uuid('checkout_token');
            $table->char('submission_signature', 64);
            $table->timestamps();

            $table->unique(['buyer_user_id', 'checkout_token']);
        });

        Schema::table('purchases', function (Blueprint $table): void {
            $table->foreignUuid('checkout_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('checkout_position')->nullable();

            $table->unique(['checkout_id', 'checkout_position']);
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table): void {
            $table->dropForeign(['checkout_id']);
            $table->dropUnique(['checkout_id', 'checkout_position']);
            $table->dropColumn(['checkout_id', 'checkout_position']);
        });

        Schema::dropIfExists('checkouts');
    }
};
