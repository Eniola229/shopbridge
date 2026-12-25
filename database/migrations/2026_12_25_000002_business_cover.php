<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Extra shops are covered by the plan of the owner's paying business. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', fn (Blueprint $t) => $t->uuid('covered_by')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('businesses', fn (Blueprint $t) => $t->dropColumn('covered_by'));
    }
};
