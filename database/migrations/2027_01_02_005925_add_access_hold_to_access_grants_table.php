<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** Run the migrations. */
    public function up(): void
    {
        Schema::table('access_grants', function (Blueprint $table): void {
            $table->string('access_hold')->nullable();
        });
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        if (DB::table('access_grants')->whereNotNull('access_hold')->exists()) {
            throw new RuntimeException('Removing access holds could activate unverified training periods.');
        }
        Schema::table('access_grants', function (Blueprint $table): void {
            $table->dropColumn('access_hold');
        });
    }
};
