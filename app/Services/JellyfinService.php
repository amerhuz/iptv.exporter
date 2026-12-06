<?php

namespace App\Services;

use App\Support\TitleName;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Optional Jellyfin lookups: is a movie or series already in the library, and which episodes does it have.
 * Does nothing unless JELLYFIN_BASE_URL and JELLYFIN_API_KEY are set. Errors are thrown to the caller.
 */
class JellyfinService
{
    public function configured(): bool
    {
        return filled(config('services.jellyfin.base_url')) && filled(config('services.jellyfin.api_key'));
    }

    /**
     * Find a library item. Matches the TMDB id (Jellyfin metadata), then "[tmdbid-N]" in the path (our download
     * naming), then the title without "(year)"/"(US)" parts.
     *
     * @param  string  $kind  Series or Movie
     * @param  list<string>  $names
     * @return array{id: string, name: string, path: string, matched_by: string}|null
     */
    public function findItem(string $kind, int $tmdb_id, array $names): ?array
    {
        $items = $this->items($kind);

        if ($tmdb_id > 0) {
            foreach ($items as $item) {
                if ((string) ($item['ProviderIds']['Tmdb'] ?? '') === (string) $tmdb_id) {
                    return $this->match($item, 'tmdb');
                }
            }
            foreach ($items as $item) {
                if (stripos((string) ($item['Path'] ?? ''), "[tmdbid-{$tmdb_id}]") !== false) {
                    return $this->match($item, 'path');
                }
            }
        }

        $keys = array_filter(array_map([self::class, 'nameKey'], $names));
        foreach ($items as $item) {
            if (in_array(self::nameKey($item['Name'] ?? ''), $keys, true)) {
                return $this->match($item, 'name');
            }
        }

        return null;
    }

    /**
     * Episodes Jellyfin has files for, as "season:episode" keys, and the folder each season's files sit in.
     * Not cached, so a check right after a library scan is accurate.
     *
     * @param  string  $show_path  the series item's Path (its show folder)
     * @return array{keys: array<string, true>, season_dirs: array<int, string>}
     */
    public function episodes(string $series_id, string $show_path = ''): array
    {
        $response = $this->client()->get("/Shows/{$series_id}/Episodes", ['Fields' => 'Path'])->throwUnlessStatus(200);
        $items = $response->json('Items') ?? [];

        return ['keys' => self::episodeKeys($items), 'season_dirs' => self::seasonDirs($items, $show_path)];
    }

    /**
     * Per season, the folder its files are in, relative to the show folder: "Season 1", "mais.s01", or "" when
     * the files sit directly in the show folder. The most common folder wins; files nested deeper are ignored.
     *
     * @return array<int, string>
     */
    public static function seasonDirs(array $items, string $show_path): array
    {
        $show = rtrim(str_replace('\\', '/', $show_path), '/');
        if ($show === '') {
            return [];
        }
        $counts = [];
        foreach ($items as $item) {
            $path = str_replace('\\', '/', (string) ($item['Path'] ?? ''));
            if (($item['LocationType'] ?? '') === 'Virtual' || ! isset($item['ParentIndexNumber']) || ! str_starts_with($path, $show.'/')) {
                continue;
            }
            $dir = dirname(substr($path, strlen($show) + 1));
            $dir = $dir === '.' ? '' : $dir;
            if (! str_contains($dir, '/')) {
                $counts[(int) $item['ParentIndexNumber']][$dir] = ($counts[(int) $item['ParentIndexNumber']][$dir] ?? 0) + 1;
            }
        }
        $dirs = [];
        foreach ($counts as $season => $by_dir) {
            arsort($by_dir);
            $dirs[$season] = (string) array_key_first($by_dir);
        }
        ksort($dirs);

        return $dirs;
    }

    /**
     * @return array<string, true>
     */
    public static function episodeKeys(array $items): array
    {
        $keys = [];
        foreach ($items as $item) {
            // "Virtual" items are Jellyfin's placeholders for missing episodes.
            if (($item['LocationType'] ?? '') === 'Virtual' || ! isset($item['ParentIndexNumber'], $item['IndexNumber'])) {
                continue;
            }
            $last = max((int) $item['IndexNumber'], (int) ($item['IndexNumberEnd'] ?? 0)); // multi-episode files
            for ($episode = (int) $item['IndexNumber']; $episode <= $last; $episode++) {
                $keys[(int) $item['ParentIndexNumber'].':'.$episode] = true;
            }
        }

        return $keys;
    }

    /**
     * Where Jellyfin's copy lives, so new downloads go into the very same folder.
     * Series: the show folder; movies: the folder holding the file. `root` is the folder above it (e.g. "kids"),
     * `title` the folder name without "[tmdbid-N]" and "(year)", used to name new files.
     *
     * @return array{folder: string, title: string, root: string, path: string}|null
     */
    public static function location(string $kind, string $path): ?array
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');
        $dir = $kind === 'Movie' ? dirname($path) : $path;
        $folder = basename($dir);
        if ($path === '' || $folder === '' || $folder === '.' || $folder === '/') {
            return null;
        }
        $title = trim(preg_replace('/[.\s]*\[tmdbid-\d+\]$/i', '', $folder), ' .');
        $title = trim(preg_replace('/[.\s]*\((19|20)\d{2}\)$/', '', $title), ' .') ?: $title;
        $root = basename(dirname($dir));

        return ['folder' => $folder, 'title' => $title, 'root' => in_array($root, ['.', '/'], true) ? '' : $root, 'path' => $path];
    }

    /** "The Ark (2023) (US)" -> "the ark" */
    public static function nameKey(?string $name): string
    {
        $name = preg_replace('/\s*[\(\[][^\)\]]*[\)\]]/u', '', TitleName::strip((string) $name));

        return trim(preg_replace('/\s+/u', ' ', TitleName::normalize($name)));
    }

    private function items(string $kind): array
    {
        // Cached briefly: a library has a few hundred items, and the check is pressed one title at a time.
        $key = 'jellyfin:items:'.$kind.':'.md5(config('services.jellyfin.base_url'));

        return Cache::remember($key, 60, fn () => $this->client()
            ->get('/Items', ['Recursive' => 'true', 'IncludeItemTypes' => $kind, 'Fields' => 'ProviderIds,Path'])
            ->throwUnlessStatus(200)
            ->json('Items') ?? []);
    }

    private function match(array $item, string $matched_by): array
    {
        return ['id' => (string) $item['Id'], 'name' => (string) ($item['Name'] ?? ''), 'path' => (string) ($item['Path'] ?? ''), 'matched_by' => $matched_by];
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.jellyfin.base_url'), '/'))
            ->timeout(10)
            ->acceptJson()
            ->withHeaders(['Authorization' => 'MediaBrowser Token="'.config('services.jellyfin.api_key').'"']);
    }
}
