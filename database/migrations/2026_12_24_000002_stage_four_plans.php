<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 80);
            $t->string('slug', 90)->unique();
            $t->string('badge', 30)->nullable();
            $t->string('description', 255)->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('active')->default(true);
            $t->unsignedBigInteger('monthly_minor'); // USD cents
            $t->unsignedTinyInteger('yearly_discount')->default(20);
            $t->text('items')->nullable();  // lines shown on the pricing page
            $t->text('limits')->nullable(); // {feature: number}
            $t->timestamps();
        });
        Schema::table('businesses', fn (Blueprint $t) => $t->uuid('plan_id')->nullable()->index());
        Schema::create('exchange_rates', function (Blueprint $t) {
            $t->string('currency', 3)->primary();
            $t->decimal('rate', 20, 8);
            $t->timestamp('fetched_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
        Schema::table('businesses', function (Blueprint $t) {
            $t->dropIndex(['plan_id']);
            $t->dropColumn('plan_id');
        });
        Schema::dropIfExists('plans');
    }
};
