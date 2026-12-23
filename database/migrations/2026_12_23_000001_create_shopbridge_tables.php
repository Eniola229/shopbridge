<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamp('updated_at')->nullable();
        });

        Schema::create('businesses', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('owner_id')->index();
            $t->string('name');
            $t->string('currency', 3)->default('USD');
            $t->timestamps();
            $t->softDeletes();
            $t->foreign('owner_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('business_members', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id');
            $t->uuid('user_id')->index();
            $t->string('role', 20); // owner | manager | sales_agent | viewer
            $t->timestamps();
            $t->unique(['business_id', 'user_id']);
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->string('name', 190);
            $t->string('category', 80)->nullable();
            $t->text('description')->nullable();
            $t->string('sku', 60)->nullable();
            $t->unsignedBigInteger('price_minor');
            $t->unsignedBigInteger('compare_at_minor')->nullable();
            $t->string('currency', 3);
            $t->unsignedInteger('stock')->nullable();     // null = not tracked
            $t->unsignedInteger('low_stock')->nullable();
            $t->json('images')->nullable();               // R2 object keys, first is the main picture
            $t->json('variants')->nullable();             // [{name, price_minor, stock, sku}]
            $t->string('status', 10)->default('draft')->index(); // draft | active
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['business_id', 'sku']);
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });

        Schema::create('uploads', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->string('r2_key')->unique();
            $t->string('mime', 60);
            $t->unsignedBigInteger('size');
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });

        Schema::create('email_messages', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('message_id')->nullable()->index();
            $t->string('recipient')->index();
            $t->string('subject')->nullable();
            $t->string('status', 30)->default('sent');
            $t->timestamps();
        });

        Schema::create('webhook_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('provider', 30);
            $t->string('event_id')->unique();
            $t->json('payload');
            $t->timestamps();
        });

        Schema::create('suppressions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('email')->unique();
            $t->string('reason', 30);
            $t->timestamps();
        });

        Schema::create('cookie_consents', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('visitor_id', 40)->index();
            $t->boolean('analytics');
            $t->boolean('marketing');
            $t->string('ip', 45)->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamp('created_at')->nullable();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->boolean('tracking_consent')->default(false);
        });
    }

    public function down(): void
    {
        foreach (['cookie_consents', 'suppressions', 'webhook_events', 'email_messages', 'uploads', 'products', 'business_members', 'businesses', 'settings'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('tracking_consent'));
    }
};
