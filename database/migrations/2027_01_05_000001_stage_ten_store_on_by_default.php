<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Every business gets a store page from the start; the owner can still turn it off. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', fn (Blueprint $t) => $t->boolean('web_ordering')->default(true)->change());
        DB::table('businesses')->update(['web_ordering' => true]);
    }

    public function down(): void
    {
        Schema::table('businesses', fn (Blueprint $t) => $t->boolean('web_ordering')->default(false)->change());
    }
};
