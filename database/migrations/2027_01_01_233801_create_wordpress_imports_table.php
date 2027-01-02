<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** Run the migrations. */
    public function up(): void
    {
        Schema::create('wordpress_registrations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('imported_by')->constrained('users');
            $table->unsignedBigInteger('registration_id')->unique();
            $table->longText('source_data');
            $table->string('status')->index();
            $table->string('reason');
            $table->foreignUuid('payer_user_id')->nullable()->constrained('users');
            $table->foreignUuid('person_id')->nullable()->constrained('people');
            $table->foreignUuid('purchase_id')->nullable()->unique()->constrained('purchases');
            $table->unsignedInteger('revision')->default(1);
            $table->foreignUuid('resolved_by')->nullable()->constrained('users');
            $table->timestamp('resolved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        Schema::dropIfExists('wordpress_registrations');
    }
};
