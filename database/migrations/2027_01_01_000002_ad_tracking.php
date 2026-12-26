<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracking_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('event_id', 120)->unique();
            $t->string('name', 40);
            $t->uuid('user_id')->nullable();
            $t->text('payload');
            $t->boolean('browser_pending')->default(false);
            $t->timestamps();
            $t->index(['user_id', 'browser_pending']);
        });
        Schema::create('tracking_deliveries', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('tracking_event_id');
            $t->string('service', 20);
            $t->string('status', 10);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('error', 300)->nullable();
            $t->timestamps();
            $t->index('created_at');
            $t->foreign('tracking_event_id')->references('id')->on('tracking_events')->cascadeOnDelete();
        });
        Schema::table('users', fn (Blueprint $t) => $t->text('tracking_data')->nullable());
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_deliveries');
        Schema::dropIfExists('tracking_events');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('tracking_data'));
    }
};
