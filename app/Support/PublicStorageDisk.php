<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** Public media: R2 (disk public) with optional local fallback while migrating. */
final class PublicStorageDisk
{
    public static function usesCloud(): bool
    {
        return config('filesystems.disks.public.driver') === 's3';
    }

    public static function primary()
    {
        return Storage::disk('public');
    }

    public static function localFallback()
    {
        return Storage::disk('public_local');
    }

    private static function primaryExists(string $path): bool
    {
        if (! self::usesCloud()) {
            return self::primary()->exists($path);
        }

        return Cache::remember('cloud-image-exists:'.hash('sha256', $path), 300,
            fn () => self::primary()->exists($path));
    }

    private static function forgetMetadata(string $path): void
    {
        if (self::usesCloud()) {
            $hash = hash('sha256', $path);
            Cache::forget('cloud-image-exists:'.$hash);
            Cache::forget('cloud-image-valid:'.$hash);
        }
    }

    public static function exists(string $path): bool
    {
        if (self::primaryExists($path)) {
            return true;
        }

        return self::usesCloud()
            && filter_var(env('PUBLIC_STORAGE_FALLBACK', true), FILTER_VALIDATE_BOOL)
            && self::localFallback()->exists($path);
    }

    public static function get(string $path): ?string
    {
        if (self::primaryExists($path)) {
            $data = self::primary()->get($path);

            return is_string($data) ? $data : null;
        }

        if (self::usesCloud()
            && filter_var(env('PUBLIC_STORAGE_FALLBACK', true), FILTER_VALIDATE_BOOL)
            && self::localFallback()->exists($path)) {
            $data = self::localFallback()->get($path);

            return is_string($data) ? $data : null;
        }

        return null;
    }

    public static function put(string $path, string $contents): void
    {
        self::primary()->put($path, $contents);
        self::forgetMetadata($path);
    }

    public static function delete(string $path): void
    {
        self::primary()->delete($path);
        self::forgetMetadata($path);

        if (self::usesCloud() && self::localFallback()->exists($path)) {
            self::localFallback()->delete($path);
        }
    }

    public static function ensureDirectory(string $directory): void
    {
        $path = trim($directory, '/');

        if ($path === '') {
            return;
        }

        if (! self::primary()->exists($path)) {
            self::primary()->makeDirectory($path);
        }
    }

    public static function publicUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $path = ltrim($path, '/');

        if (self::primaryExists($path)) {
            $url = self::primary()->url($path);

            return $url !== '' ? $url : null;
        }

        if (self::usesCloud()
            && filter_var(env('PUBLIC_STORAGE_FALLBACK', true), FILTER_VALIDATE_BOOL)
            && self::localFallback()->exists($path)) {
            return asset('storage/'.$path);
        }

        return null;
    }
}