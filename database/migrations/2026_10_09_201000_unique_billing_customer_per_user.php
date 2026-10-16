<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('billing_customers', fn (Blueprint $table) => $table->unique('payer_user_id'));
    }

    public function down(): void
    {
        Schema::table('billing_customers', fn (Blueprint $table) => $table->dropUnique('billing_customers_payer_user_id_unique'));
    }
};
