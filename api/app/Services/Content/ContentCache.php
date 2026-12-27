<?php

namespace App\Services\Content;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Versioned content cache. Every key includes the data version.
 * A write bumps the version, so readers see fresh data at once.
 * Works with the file cache now and Redis later by changing CACHE_STORE.
 */
class ContentCache
{
    private ?string $version = null;

    public function version(): string
    {
        if ($this->version === null) {
            $this->version = (string) (Setting::where('name', 'data_version')->value('value') ?? '1');
        }

        return $this->version;
    }

    public function bump(): string
    {
        $next = (string) ((int) $this->version() + 1);

        Setting::updateOrCreate(['name' => 'data_version'], ['value' => $next]);
        $this->version = $next;

        return $next;
    }

    public function remember(string $key, callable $callback): mixed
    {
        $ttl = max(1, (int) config('honey.cache.ttl', 3600));

        return Cache::remember('hd:v'.$this->version().':'.$key, $ttl, $callback);
    }
}
