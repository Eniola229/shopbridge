<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->string('type', 10)->default('physical');
            $t->unsignedInteger('weight_grams')->nullable();
            foreach (['length_cm', 'width_cm', 'height_cm'] as $c) {
                $t->unsignedInteger($c)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['type', 'weight_grams', 'length_cm', 'width_cm', 'height_cm']));
    }
};
