<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Turns automatic replies on for shops already connected. A shop that saved the switch keeps its choice. */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('channel_connections')->where('status', '!=', 'disconnected')->distinct()->pluck('business_id');
        foreach (DB::table('businesses')->whereIn('id', $ids)->get(['id', 'ai_settings']) as $b) {
            $saved = json_decode((string) $b->ai_settings, true) ?: [];
            if (array_key_exists('agent', $saved)) {
                continue;
            }
            DB::table('businesses')->where('id', $b->id)->update(['ai_settings' => json_encode(['agent' => true] + $saved + ['permissions' => []])]);
            DB::table('channel_connections')->where('business_id', $b->id)->where('status', '!=', 'disconnected')->update(['auto_reply' => true]);
        }
    }

    public function down(): void
    {
        // The previous choices are not known, so nothing is changed back.
    }
};
