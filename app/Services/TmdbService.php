<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Optional themoviedb.org lookups (English title, cast photos, backdrop, trailer).
 * Does nothing unless TMDB_API_KEY is set. Responses are cached for a week.
 */
class TmdbService
{
    private const BASE_URL = 'https://api.themoviedb.org/3';

    private const IMAGE_URL = 'https://image.tmdb.org/t/p/';

    public function enabled(): bool
    {
        return filled(config('services.tmdb.api_key'));
    }

    public function movie($tmdb_id): ?array
    {
        return $this->get('movie', $tmdb_id);
    }

    public function tv($tmdb_id): ?array
    {
        return $this->get('tv', $tmdb_id);
    }

    public static function image(?string $path, string $size = 'w185'): ?string
    {
        return $path ? self::IMAGE_URL.$size.$path : null;
    }

    private function get(string $kind, $tmdb_id): ?array
    {
        $tmdb_id = (int) $tmdb_id;
        if (! $this->enabled() || $tmdb_id <= 0) {
            return null;
        }

        $key = "tmdb:{$kind}:{$tmdb_id}";
        if (Cache::has($key)) {
            return Cache::get($key) ?: null;
        }

        try {
            $api_key = config('services.tmdb.api_key');
            $request = Http::timeout(8)->acceptJson();
            $query = ['append_to_response' => 'credits,videos', 'language' => 'en-US'];
            // v4 read access tokens are JWTs; v3 keys are 32 hex characters.
            if (str_starts_with($api_key, 'eyJ')) {
                $request = $request->withToken($api_key);
            } else {
                $query['api_key'] = $api_key;
            }
            $response = $request->get(self::BASE_URL."/{$kind}/{$tmdb_id}", $query);
        } catch (\Throwable $e) {
            Log::warning("TMDB {$kind} {$tmdb_id}: {$e->getMessage()}");

            return null;
        }

        if ($response->successful()) {
            Cache::put($key, $response->json(), now()->addWeek());

            return $response->json();
        }

        // Remember misses for a day (unknown id), other errors only briefly.
        Cache::put($key, false, $response->status() === 404 ? now()->addDay() : now()->addMinutes(10));
        Log::warning("TMDB {$kind} {$tmdb_id}: HTTP {$response->status()}");

        return null;
    }
}
