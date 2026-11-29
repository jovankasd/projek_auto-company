<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = ['group', 'key', 'value', 'type'];

    /**
     * Memoisasi per-request untuk mencegah pembacaan cache/DB berulang.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $memo = null;

    protected static function booted(): void
    {
        static::saved(function (Setting $setting) {
            self::$memo = null;
            Cache::forget("setting.{$setting->key}");
            Cache::forget('settings.all');
        });

        static::deleted(function (Setting $setting) {
            self::$memo = null;
            Cache::forget("setting.{$setting->key}");
            Cache::forget('settings.all');
        });
    }

    /**
     * @return array<string, mixed>
     */
    private static function loadAll(): array
    {
        if (self::$memo !== null) {
            return self::$memo;
        }

        /** @var array<string, mixed> $all */
        $all = Cache::rememberForever('settings.all', function (): array {
            $result = [];
            foreach (static::all() as $setting) {
                $result[$setting->key] = match ($setting->type) {
                    'integer' => (int) $setting->value,
                    'boolean' => filter_var($setting->value, FILTER_VALIDATE_BOOLEAN),
                    'json' => json_decode((string) $setting->value, true),
                    default => $setting->value,
                };
            }

            return $result;
        });

        self::$memo = $all;

        return $all;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::loadAll();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function set(string $key, mixed $value, string $group = 'general', string $type = 'string'): self
    {
        $stringValue = match ($type) {
            'json' => is_array($value) ? json_encode($value) : (string) $value,
            'boolean' => $value ? '1' : '0',
            default => (string) $value,
        };

        $setting = static::updateOrCreate(
            ['key' => $key],
            [
                'value' => $stringValue,
                'group' => $group,
                'type' => $type,
            ]
        );

        self::$memo = null;
        Cache::forget("setting.{$key}");
        Cache::forget('settings.all');

        return $setting;
    }
}
