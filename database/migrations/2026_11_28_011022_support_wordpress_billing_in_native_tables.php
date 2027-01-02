<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** Run the migrations. */
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table): void {
            $table->string('billing_origin')->default('laravel');
        });

        Schema::table('billing_subscriptions', function (Blueprint $table): void {
            $table->string('billing_origin')->default('laravel');
        });

        DB::table('billing_subscriptions')->update(['billing_origin' => DB::raw('billing_owner')]);

        Schema::table('billing_customers', function (Blueprint $table): void {
            $table->string('billing_origin')->default('laravel');
            $table->index(['payer_user_id', 'billing_origin']);

            // A payer can have several imported customers but only one Laravel checkout customer.
            $table->string('checkout_payer_user_id', 36)
                ->nullable()
                ->virtualAs("CASE WHEN billing_origin = 'laravel' THEN RTRIM(payer_user_id) END")
                ->unique();
        });

        Schema::table('billing_customers', fn (Blueprint $table) => $table->dropUnique(['payer_user_id']));
    }

    /** Reverse the migrations. */
    public function down(): void
    {
        if (DB::table('purchases')->where('billing_origin', 'wordpress')->exists()
            || DB::table('billing_customers')->where('billing_origin', 'wordpress')->exists()
            || DB::table('billing_subscriptions')->whereColumn('billing_origin', '!=', 'billing_owner')->exists()) {
            throw new LogicException('Cannot discard imported or transferred billing history.');
        }

        Schema::table('billing_customers', fn (Blueprint $table) => $table->unique('payer_user_id'));

        Schema::table('billing_customers', function (Blueprint $table): void {
            $table->dropUnique(['checkout_payer_user_id']);
            $table->dropIndex(['payer_user_id', 'billing_origin']);
            $table->dropColumn('checkout_payer_user_id');
            $table->dropColumn('billing_origin');
        });

        Schema::table('billing_subscriptions', fn (Blueprint $table) => $table->dropColumn('billing_origin'));
        Schema::table('purchases', fn (Blueprint $table) => $table->dropColumn('billing_origin'));
    }
};
