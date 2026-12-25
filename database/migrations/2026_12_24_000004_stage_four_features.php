<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('features', function (Blueprint $t) {
            $t->string('key', 40)->primary();
            $t->string('name', 80);
            $t->string('area', 40);
            $t->string('unit', 30)->nullable(); // null = simply on or off
            $t->unsignedInteger('sort')->default(0);
            $t->string('status', 10)->default('active'); // active | paused | retired
            $t->string('message', 255)->nullable();
            $t->timestamp('resume_at')->nullable();
        });
        Schema::create('plan_features', function (Blueprint $t) {
            $t->uuid('plan_id');
            $t->string('feature_key', 40);
            $t->boolean('enabled')->default(false);
            $t->unsignedBigInteger('quota')->nullable(); // null = no limit
            $t->primary(['plan_id', 'feature_key']);
            $t->foreign('plan_id')->references('id')->on('plans')->cascadeOnDelete();
        });
        Schema::create('feature_overrides', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id');
            $t->string('feature_key', 40);
            $t->boolean('enabled');
            $t->unsignedBigInteger('quota')->nullable();
            $t->string('reason', 255);
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'feature_key']);
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['feature_overrides', 'plan_features', 'features'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
