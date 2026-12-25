<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Clear what the failed runs left behind.
        $this->down();

        Schema::create('coupons', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('code', 40)->unique();
            $t->string('type', 7);
            $t->unsignedInteger('value');
            $t->string('duration', 9);
            $t->unsignedSmallInteger('periods')->nullable();
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->unsignedInteger('max_redemptions')->nullable();
            $t->unsignedInteger('redeemed')->default(0);
            $t->uuid('plan_id')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::table('plans', function (Blueprint $t) {
            $t->string('discount_type', 7)->nullable();
            $t->unsignedInteger('discount_value')->default(0);
            $t->timestamp('discount_from')->nullable();
            $t->timestamp('discount_to')->nullable();
        });
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->uuid('coupon_id')->nullable();
            $t->unsignedBigInteger('full_amount_minor')->nullable();
            $t->unsignedSmallInteger('discount_left')->nullable();
            $t->timestamp('counted_period')->nullable();
        });
        Schema::create('billing_invoices', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('number', 30)->unique();
            $t->string('charge_id', 80)->unique();
            $t->uuid('subscription_id')->index();
            $t->uuid('business_id')->index();
            $t->string('plan_name', 80);
            $t->unsignedBigInteger('amount_minor');
            $t->string('currency', 3);
            $t->timestamp('period_start')->nullable();
            $t->timestamp('period_end')->nullable();
            $t->timestamp('paid_at')->useCurrent();
            $t->timestamp('refunded_at')->nullable();
        });
        Schema::create('billing_notices', function (Blueprint $t) {
            $t->uuid('subscription_id');
            $t->string('notice', 60);
            $t->primary(['subscription_id', 'notice']);
        });
        Schema::create('connections', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id');
            $t->string('provider', 20);
            $t->text('secret');
            $t->text('webhook_secret')->nullable();
            $t->text('meta')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'provider']);
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('order_id')->index();
            $t->uuid('connection_id')->index();
            $t->string('provider', 20);
            $t->string('reference', 40)->unique();
            $t->string('provider_ref', 120)->nullable();
            $t->unsignedBigInteger('amount_minor');
            $t->string('currency', 3);
            $t->string('status', 8)->default('pending');
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
        Schema::table('orders', fn (Blueprint $t) => $t->string('pay_token', 48)->nullable()->unique());
        Schema::create('shipments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('order_id')->index();
            $t->string('provider', 20);
            $t->string('courier', 120);
            $t->unsignedBigInteger('cost_minor')->default(0);
            $t->string('currency', 3);
            $t->string('tracking_number', 120)->nullable();
            $t->string('tracking_url', 500)->nullable();
            $t->string('status', 12)->default('pending');
            $t->text('address');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['shipments', 'payments', 'connections', 'billing_notices', 'billing_invoices', 'coupons'] as $table) {
            Schema::dropIfExists($table);
        }

        $added = [
            'orders' => ['pay_token'],
            'subscriptions' => ['coupon_id', 'full_amount_minor', 'discount_left', 'counted_period'],
            'plans' => ['discount_type', 'discount_value', 'discount_from', 'discount_to'],
        ];
        foreach ($added as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
    }
};