<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $t) {
            $t->uuid('connection_id')->nullable();
            $t->string('provider_ref', 80)->nullable();
            $t->string('courier_ref', 80)->nullable();
            $t->string('label_url', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn(['connection_id', 'provider_ref', 'courier_ref', 'label_url']));
    }
};
