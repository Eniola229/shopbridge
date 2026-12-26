<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_broadcasts', function (Blueprint $t) {
            $t->boolean('popup')->default(false);
            $t->string('media_key', 200)->nullable();
            $t->string('media_type', 40)->nullable();
            $t->string('button_label', 40)->nullable();
        });
        Schema::table('app_notifications', function (Blueprint $t) {
            $t->boolean('popup')->default(false);
            $t->timestamp('popup_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('notification_broadcasts', fn (Blueprint $t) => $t->dropColumn(['popup', 'media_key', 'media_type', 'button_label']));
        Schema::table('app_notifications', fn (Blueprint $t) => $t->dropColumn(['popup', 'popup_seen_at']));
    }
};
