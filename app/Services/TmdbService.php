<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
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

    /** A person with their full filmography (combined_credits). */
    public function person($tmdb_id): ?array
    {
        return $this->get('person', $tmdb_id, ['append_to_response' => 'combined_credits', 'language' => 'en-US']);
    }

    /**
     * Genres for many movies at once (used by iptv:genres). Not cached here: the caller stores the results.
     *
     * @param  list<int>  $ids
     * @return array{genres: array<int, list<string>|null>, retry: list<int>, error: ?string} null genres = TMDB has no such movie;
     *                                                                                        retry = rate-limited or failed, error = the first failure
     */
    public function movieGenres(array $ids): array
    {
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn ($id) => $this->authorize($pool->as((string) $id)->connectTimeout(5)->timeout(15))
                ->get(self::BASE_URL."/movie/{$id}", $this->authQuery(['language' => 'en-US'])),
            $ids,
        ));

        $genres = [];
        $retry = [];
        $error = null;
        foreach ($ids as $id) {
            $response = $responses[(string) $id] ?? null;
            if ($response instanceof \Illuminate\Http\Client\Response && $response->successful()) {
                $genres[$id] = array_column($response->json('genres') ?? [], 'name');
            } elseif ($response instanceof \Illuminate\Http\Client\Response && $response->status() === 404) {
                $genres[$id] = null;
            } else {
                $retry[] = $id;
                $error ??= $response instanceof \Illuminate\Http\Client\Response ? "HTTP {$response->status()}" : ($response instanceof \Throwable ? $response->getMessage() : 'no response');
            }
        }

        return ['genres' => $genres, 'retry' => $retry, 'error' => $error];
    }

    public static function image(?string $path, string $size = 'w185'): ?string
    {
        return $path ? self::IMAGE_URL.$size.$path : null;
    }

    private function get(string $kind, $tmdb_id, ?array $query = null): ?array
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
            $query ??= ['append_to_response' => 'credits,videos', 'language' => 'en-US'];
            $response = $this->authorize(Http::timeout(8))->get(self::BASE_URL."/{$kind}/{$tmdb_id}", $this->authQuery($query));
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

    // v4 read access tokens are JWTs (sent as a bearer token); v3 keys are 32 hex characters (sent as ?api_key=).
    private function authorize(PendingRequest $request): PendingRequest
    {
        $api_key = (string) config('services.tmdb.api_key');
        $request = $request->acceptJson();

        return str_starts_with($api_key, 'eyJ') ? $request->withToken($api_key) : $request;
    }

    private function authQuery(array $query): array
    {
        $api_key = (string) config('services.tmdb.api_key');

        return str_starts_with($api_key, 'eyJ') ? $query : $query + ['api_key' => $api_key];
    }
}
