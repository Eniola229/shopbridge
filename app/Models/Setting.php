<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Small key/value store for admin-editable settings. */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['updated_at' => 'datetime'];
    }

    private static function all_(): array
    {
        return Cache::rememberForever('settings.all', fn () => self::query()->pluck('value', 'key')->all());
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all_();

        return array_key_exists($key, $all) && $all[$key] !== null ? $all[$key] : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);

        return $v === null ? $default : in_array((string) $v, ['1', 'true', 'on', 'yes'], true);
    }

    public static function json(string $key, array $default = []): array
    {
        $v = self::get($key);
        $decoded = is_string($v) ? json_decode($v, true) : null;

        return is_array($decoded) ? $decoded : $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $value = is_array($value) ? json_encode($value) : (is_bool($value) ? ($value ? '1' : '0') : $value);
        self::updateOrCreate(['key' => $key], ['value' => $value, 'updated_at' => now()]);
        Cache::forget('settings.all');
    }

    public static function forget(string $key): void
    {
        self::where('key', $key)->delete();
        Cache::forget('settings.all');
    }
}
