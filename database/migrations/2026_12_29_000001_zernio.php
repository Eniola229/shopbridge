<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Adds Zernio IDs. Nothing is deleted: old connections are marked for reconnecting and keep their chats. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', fn (Blueprint $t) => $t->string('zernio_profile_id', 40)->nullable());
        Schema::table('conversations', function (Blueprint $t) {
            $t->string('zernio_conversation_id', 80)->nullable();
            $t->index(['channel_connection_id', 'zernio_conversation_id'], 'conversations_zernio_index');
        });
        DB::table('channel_connections')->where('status', '!=', 'disconnected')->update([
            'status' => 'reconnect', 'last_inbound_at' => null, 'last_outbound_at' => null,
            'last_error' => 'Messaging has moved to a new service. Connect this account again.', 'updated_at' => now(),
        ]);
        cache()->forget('channels:live');
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $t) {
            $t->dropIndex('conversations_zernio_index');
            $t->dropColumn('zernio_conversation_id');
        });
        Schema::table('businesses', fn (Blueprint $t) => $t->dropColumn('zernio_profile_id'));
    }
};
