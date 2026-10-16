<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->text('terms')->nullable();
        });
        Schema::table('purchases', function (Blueprint $table): void {
            $table->text('terms')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchases', fn (Blueprint $table) => $table->dropColumn(['terms', 'terms_accepted_at']));
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('terms'));
    }
};
