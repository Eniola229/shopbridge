<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $t) {
            $t->text('setup_state')->nullable();
            $t->text('shipping_policy')->nullable();
            $t->text('ai_personality')->nullable();
            $t->string('ai_languages', 190)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('businesses', fn (Blueprint $t) => $t->dropColumn(['setup_state', 'shipping_policy', 'ai_personality', 'ai_languages']));
    }
};
