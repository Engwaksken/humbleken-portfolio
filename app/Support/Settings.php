<?php

namespace App\Support;

use App\Models\Settings as SettingsModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class Settings
{
    /** Settings that hold uploaded branding images served from /site-assets/{key}. */
    public const BRANDING_FILES = ['logo', 'logo_dark', 'sticky_logo', 'favicon', 'owner_photo'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = Cache::rememberForever("settings.{$key}", fn () => static::model()->where('key', $key)->value('value'));

        return $value ?? $default;
    }

    /**
     * Public URL of an uploaded file stored under a setting (logo, sticky logo, favicon), or null if unset or missing.
     * The version changes with the file, so browsers show a replacement straight away.
     */
    public static function publicFileUrl(string $key): ?string
    {
        $path = static::get($key);

        if (! in_array($key, static::BRANDING_FILES, true) || ! is_string($path) || $path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return route('site-assets.show', ['key' => $key, 'v' => substr(md5($path), 0, 8)]);
    }

    /**
     * Links to the owner's public profiles, by platform. Anything but http(s) is dropped.
     *
     * @return array<string, string>
     */
    public static function socialLinks(): array
    {
        $links = static::get('social_links');
        $links = is_string($links) ? json_decode($links, true) : $links;

        return collect(is_array($links) ? $links : [])
            ->filter(fn ($url): bool => is_string($url) && preg_match('#^https?://#i', trim($url)) === 1)
            ->map(fn (string $url): string => trim($url))
            ->all();
    }

    public static function set(string $key, mixed $value): void
    {
        static::model()->updateOrCreate(['key' => $key], ['value' => static::normalize($value)]);

        Cache::forget("settings.{$key}");
    }

    public static function all(): array
    {
        return static::model()->pluck('value', 'key')->all();
    }

    public static function forget(string $key): void
    {
        static::model()->where('key', $key)->delete();

        Cache::forget("settings.{$key}");
    }

    protected static function model(): Builder
    {
        return SettingsModel::query();
    }

    protected static function normalize(mixed $value): mixed
    {
        if (is_array($value) || is_object($value)) {
            return json_encode($value);
        }

        if ($value === null) {
            return null;
        }

        return (string) $value;
    }
}
