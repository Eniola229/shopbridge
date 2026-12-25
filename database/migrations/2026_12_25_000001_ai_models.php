<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Moves the single Anthropic key and the typed model names into the new list of models. */
return new class extends Migration
{
    public function up(): void
    {
        $get = fn (string $key) => DB::table('settings')->where('key', $key)->value('value');
        $set = fn (string $key, ?string $value) => DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now()]);
        $secret = $get('ai.vision.key');
        if (! $secret || $get('ai.models') !== null) {
            return;
        }

        $models = [];
        $add = function (string $name) use (&$models, $secret) {
            $models[$name] ??= ['id' => (string) Str::uuid(), 'name' => 'Claude ('.$name.')', 'provider' => 'anthropic', 'model' => $name, 'base_url' => null, 'key' => $secret];

            return $models[$name]['id'];
        };
        $set('ai.default', $add($get('ai.vision.model') ?: 'claude-sonnet-5-6'));
        foreach (DB::table('settings')->where('key', 'like', 'ai.task.%')->get() as $row) {
            if ($row->value) {
                $set($row->key, $add($row->value));
            }
        }
        $set('ai.models', json_encode(array_values($models)));
        DB::table('settings')->whereIn('key', ['ai.vision.key', 'ai.vision.model'])->delete();
        Cache::forget('settings.all');
    }

    public function down(): void {}
};
