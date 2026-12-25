<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $t) {
            $t->text('delivery_zones')->nullable();
            $t->boolean('tax_inclusive')->default(false);
            $t->boolean('tax_shipping')->default(false);
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->unsignedBigInteger('shipping_minor')->default(0);
            $t->string('delivery_zone', 60)->nullable();
            $t->boolean('tax_inclusive')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['shipping_minor', 'delivery_zone', 'tax_inclusive']));
        Schema::table('businesses', fn (Blueprint $t) => $t->dropColumn(['delivery_zones', 'tax_inclusive', 'tax_shipping']));
    }
};
