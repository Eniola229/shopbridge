<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_domains', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->unique(); // one domain per store
            $t->string('hostname', 253)->unique();
            $t->string('provider_id', 100);
            $t->string('status', 20);
            $t->json('records')->nullable();
            $t->string('reason', 500)->nullable();
            $t->timestamps();
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_domains');
    }
};
