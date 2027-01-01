<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

class MediaStorage
{
    public const DEFAULT_CACHE_CONTROL = 'public, max-age=31536000, immutable';

    /**
     * Store an uploaded media file on the configured media disk (local `public` or Cloudflare `r2`)
     * with immutable Cache-Control metadata and return its public URL, or null on failure.
     */
    public function storeImage(UploadedFile $file, string $directory = 'images'): ?string
    {
        $disk = $this->diskName();
        $cacheControl = (string) config('filesystems.media_cache_control', self::DEFAULT_CACHE_CONTROL);

        $path = $file->store($directory, [
            'disk' => $disk,
            'CacheControl' => $cacheControl,
        ]);

        if (!$path) {
            return null;
        }

        return $this->publicUrl($path, $disk);
    }

    public function diskName(): string
    {
        return (string) config('filesystems.media_disk', 'public');
    }

    public function publicUrl(string $path, ?string $disk = null): string
    {
        $disk = $disk ?? $this->diskName();
        $configuredBaseUrl = config("filesystems.disks.{$disk}.url");
        $baseUrl = is_string($configuredBaseUrl) && $configuredBaseUrl !== ''
            ? $configuredBaseUrl
            : 'https://api.onion.ar/storage';

        return rtrim($baseUrl, '/') . '/' . ltrim($path, '/');
    }
}
