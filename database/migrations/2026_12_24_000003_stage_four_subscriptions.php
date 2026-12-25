<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('plan_required')->default(false); // existing accounts are not locked out
            $t->timestamp('trial_used_at')->nullable();
        });
        Schema::table('plans', fn (Blueprint $t) => $t->unsignedSmallInteger('trial_days')->default(0));
        Schema::table('webhook_events', function (Blueprint $t) {
            $t->timestamp('processed_at')->nullable();
            $t->text('error')->nullable();
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('user_id')->index();
            $t->uuid('plan_id');
            $t->string('interval', 5);
            $t->string('status', 10); // pending trialing active past_due unpaid paused canceled refunded
            $t->unsignedBigInteger('amount_minor');
            $t->string('bachs_checkout_id', 80)->nullable();
            $t->string('bachs_subscription_id', 80)->nullable()->unique();
            $t->string('bachs_customer_id', 80)->nullable();
            $t->string('bachs_product_id', 80);
            $t->timestamp('trial_ends_at')->nullable();
            $t->timestamp('current_period_start')->nullable();
            $t->timestamp('current_period_end')->nullable();
            $t->boolean('cancel_at_period_end')->default(false);
            $t->timestamp('last_event_at')->nullable();
            $t->timestamps();
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });
        Schema::create('billing_products', function (Blueprint $t) {
            $t->string('key', 64)->primary();
            $t->uuid('plan_id')->index();
            $t->string('bachs_product_id', 80)->index();
        });
        Schema::create('billing_refunds', function (Blueprint $t) {
            $t->string('charge_id', 80)->primary();
            $t->uuid('subscription_id')->index();
            $t->boolean('full');
            $t->string('invoice_id', 80)->nullable();
            $t->timestamp('period_start')->nullable();
            $t->timestamp('period_end')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['billing_refunds', 'billing_products', 'subscriptions'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('webhook_events', fn (Blueprint $t) => $t->dropColumn(['processed_at', 'error']));
        Schema::table('plans', fn (Blueprint $t) => $t->dropColumn('trial_days'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['plan_required', 'trial_used_at']));
    }
};
