<?php

use App\Services\StoreSlug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', fn (Blueprint $t) => $t->string('slug_store', 63)->nullable()->unique());
        foreach (DB::table('businesses')->orderBy('created_at')->pluck('id') as $id) {
            StoreSlug::for($id);
        }
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $t) {
            $t->dropUnique(['slug_store']);
            $t->dropColumn('slug_store');
        });
    }
};
