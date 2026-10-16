<?php

use App\Enums\Billing\Currency;
use App\Enums\Memberships\Audience;
use App\Enums\Memberships\PlanKind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('people', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->nullable();
            $table->string('provisional_email')->nullable()->unique();
            $table->string('type')->default('member');
            $table->string('identity_review_status')->default('clear');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignUuid('person_id')->nullable()->unique()->constrained('people')->nullOnDelete();
        });

        Schema::create('guardianships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('guardian_person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignUuid('child_person_id')->constrained('people')->cascadeOnDelete();
            $table->unique(['guardian_person_id', 'child_person_id']);
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('kind', array_column(PlanKind::cases(), 'value'));
            $table->enum('audience', array_column(Audience::cases(), 'value'));
            $table->decimal('price', 10, 2);
            $table->enum('currency', array_column(Currency::cases(), 'value'))->default(Currency::EUR->value);
            $table->string('billing_interval')->nullable();
            $table->unsignedInteger('duration_days')->nullable();
            $table->unsignedInteger('visits')->nullable();
            $table->unsignedInteger('weekly_limit')->nullable();
            $table->boolean('active')->default(false);
            $table->timestamps();
        });

        Schema::create('purchases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('buyer_user_id')->constrained('users');
            $table->foreignUuid('person_id')->constrained('people');
            $table->foreignUuid('plan_id')->constrained('plans');
            $table->string('checkout_token')->unique();
            $table->string('plan_name');
            $table->enum('kind', array_column(PlanKind::cases(), 'value'));
            $table->decimal('price', 10, 2);
            $table->enum('currency', array_column(Currency::cases(), 'value'));
            $table->string('billing_interval')->nullable();
            $table->unsignedInteger('duration_days')->nullable();
            $table->unsignedInteger('visits')->nullable();
            $table->unsignedInteger('weekly_limit')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('billing_customers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('payer_user_id')->constrained('users');
            $table->string('provider_customer_id')->unique();
            $table->timestamps();
        });

        Schema::create('billing_subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('purchase_id')->unique()->constrained('purchases');
            $table->foreignUuid('billing_customer_id')->constrained('billing_customers');
            $table->string('provider_subscription_id')->nullable()->unique();
            $table->string('status')->default('pending');
            $table->string('billing_owner')->default('laravel');
            $table->timestamps();
        });

        Schema::create('payment_references', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('purchase_id')->nullable()->constrained('purchases');
            $table->foreignUuid('billing_subscription_id')->nullable()->constrained('billing_subscriptions');
            $table->string('provider')->default('mollie');
            $table->string('resource_type')->default('payment');
            $table->string('provider_resource_id');
            $table->text('checkout_url')->nullable();
            $table->string('status')->default('open');
            $table->timestamp('confirmed_at')->nullable();
            $table->unique(['provider', 'resource_type', 'provider_resource_id'], 'unique_provider_payment');
            $table->timestamps();
        });

        Schema::create('access_grants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('person_id')->constrained('people');
            $table->foreignUuid('purchase_id')->nullable()->constrained('purchases');
            $table->foreignUuid('payment_reference_id')->unique()->constrained('payment_references');
            $table->enum('kind', array_column(PlanKind::cases(), 'value'));
            $table->unsignedInteger('remaining_visits')->nullable();
            $table->unsignedInteger('weekly_limit')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('access_adjustments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('access_grant_id')->constrained('access_grants');
            $table->foreignUuid('staff_user_id')->constrained('users');
            $table->integer('visit_delta')->nullable();
            $table->timestamp('new_ends_at')->nullable();
            $table->string('reason');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_adjustments');
        Schema::dropIfExists('access_grants');
        Schema::dropIfExists('payment_references');
        Schema::dropIfExists('billing_subscriptions');
        Schema::dropIfExists('billing_customers');
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('guardianships');
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('person_id'));
        Schema::dropIfExists('people');
    }
};
