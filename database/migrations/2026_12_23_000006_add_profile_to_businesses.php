<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $t) {
            foreach (['description', 'category', 'phone', 'address', 'return_policy', 'refund_policy', 'logo_key'] as $c) {
                $t->text($c)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('businesses', fn (Blueprint $t) => $t->dropColumn(['description', 'category', 'phone', 'address', 'return_policy', 'refund_policy', 'logo_key']));
    }
};
