<?php

namespace App\Services;

use App\Enums\IptvTypeEnum;
use App\Support\Genres;
use App\Support\TitleName;
use Illuminate\Support\Facades\Cache;

/**
 * Loads a movie or series for the web UI: IPTV details (cached 10 minutes),
 * the catalogue index row and, when configured, TMDB data.
 */
class TitleDetails
{
    public function __construct(
        private Catalogue $catalogue = new Catalogue,
        private TmdbService $tmdb = new TmdbService,
    ) {}

    /**
     * Raw get_vod_info / get_series_info response, as iptv:export uses it.
     */
    public function raw(string $type, int $id): array
    {
        return Cache::remember("iptv:{$type}:{$id}", now()->addMinutes(10), function () use ($type, $id) {
            $service = new IptvService;
            $response = $type === IptvTypeEnum::SERIES ? $service->getSeriesDetails($id) : $service->getMovieDetails($id);
            $json = $response->json();
            if (! is_array($json) || empty($json['info'])) {
                throw new \RuntimeException('The IPTV provider has no details for this title.');
            }

            return $json;
        });
    }

    /**
     * Everything the detail page needs.
     */
    public function load(string $type, int $id): array
    {
        $raw = $this->raw($type, $id);
        $info = $raw['info'] ?? [];
        $row = $this->catalogue->ready() ? $this->catalogue->find($type, $id) : null;
        $is_series = $type === IptvTypeEnum::SERIES;

        $catalogue_name = $row->name ?? ($info['name'] ?? '');
        $tmdb_id = (string) ($is_series ? ($info['tmdb'] ?? ($row->tmdb ?? 0)) : ($info['tmdb_id'] ?? ($row->tmdb ?? 0)));
        $tmdb = $is_series ? $this->tmdb->tv($tmdb_id) : $this->tmdb->movie($tmdb_id);

        $release = $is_series ? ($info['release_date'] ?? ($info['releaseDate'] ?? '')) : ($info['releasedate'] ?? '');
        $backdrop = TmdbService::image($tmdb['backdrop_path'] ?? null, 'w1280') ?? (($info['backdrop_path'] ?? [])[0] ?? null);

        return [
            'type' => $type,
            'id' => $id,
            'title' => TitleName::strip($catalogue_name),
            'prefix' => TitleName::prefix($catalogue_name),
            'provider_name' => TitleName::strip($info['name'] ?? ''),
            'english_name' => $this->tmdbName($tmdb, $is_series),
            'poster' => $row->poster ?? ($is_series ? ($info['cover'] ?? null) : ($info['movie_image'] ?? ($info['cover_big'] ?? null))),
            'backdrop' => $backdrop,
            'plot' => trim($info['plot'] ?? ($info['description'] ?? '')) ?: ($tmdb['overview'] ?? ''),
            'genre' => $info['genre'] ?? '',
            // English genre names (TMDB when available) for the genre chips
            'genres' => ! empty($tmdb['genres']) ? array_map([Genres::class, 'canonical'], array_column($tmdb['genres'], 'name')) : Genres::split($info['genre'] ?? ''),
            'year' => substr((string) $release, 0, 4) ?: TitleName::year($catalogue_name),
            'rating' => (float) ($info['rating'] ?? ($row->rating ?? 0)),
            'duration' => $this->duration($info['duration'] ?? ''),
            'resolution' => $this->resolution($info['video']['height'] ?? null),
            ...$this->director($info, $tmdb, $is_series),
            'cast' => $this->cast($info, $tmdb),
            'trailer' => ($info['youtube_trailer'] ?? '') ?: $this->tmdbTrailer($tmdb),
            'tmdb_id' => $tmdb_id,
            'seasons' => $is_series ? $this->seasons($raw) : [],
        ];
    }

    /**
     * Folder-name candidates for the download panel; the default is the first one without Arabic letters.
     *
     * @return list<array{label: string, name: string, arabic: bool}>
     */
    public function suggestions(array $title): array
    {
        $candidates = [
            'Provider name' => $title['provider_name'],
            'TMDB English title' => $title['english_name'],
            'Catalogue name' => $title['title'],
        ];
        $list = [];
        foreach ($candidates as $label => $name) {
            $name = trim((string) $name);
            if ($name === '' || in_array($name, array_column($list, 'name'), true)) {
                continue;
            }
            $list[] = ['label' => $label, 'name' => $name, 'arabic' => TitleName::hasArabic($name)];
        }

        return $list;
    }

    public function defaultFolder(array $title): string
    {
        $suggestions = $this->suggestions($title);
        foreach ($suggestions as $suggestion) {
            if (! $suggestion['arabic']) {
                return $suggestion['name'];
            }
        }

        return $suggestions[0]['name'] ?? '';
    }

    /**
     * Director name and TMDB person id (for the person page link). TMDB wins when it knows the director,
     * because only then is there an id; TV shows use the creator.
     *
     * @return array{director: string, director_id: ?int}
     */
    private function director(array $info, ?array $tmdb, bool $is_series): array
    {
        $person = $is_series
            ? ($tmdb['created_by'][0] ?? null)
            : collect($tmdb['credits']['crew'] ?? [])->firstWhere('job', 'Director');

        return $person
            ? ['director' => (string) $person['name'], 'director_id' => (int) $person['id']]
            : ['director' => trim((string) ($info['director'] ?? '')), 'director_id' => null];
    }

    private function tmdbName(?array $tmdb, bool $is_series): string
    {
        if (! $tmdb) {
            return '';
        }
        $name = $is_series ? ($tmdb['name'] ?? '') : ($tmdb['title'] ?? '');
        $year = substr((string) ($is_series ? ($tmdb['first_air_date'] ?? '') : ($tmdb['release_date'] ?? '')), 0, 4);

        return $name && $year && ! $is_series ? "{$name} ({$year})" : $name;
    }

    private function tmdbTrailer(?array $tmdb): string
    {
        foreach ($tmdb['videos']['results'] ?? [] as $video) {
            if (($video['site'] ?? '') === 'YouTube' && ($video['type'] ?? '') === 'Trailer') {
                return $video['key'];
            }
        }

        return '';
    }

    /**
     * @return list<array{id: ?int, name: string, character: string, photo: ?string}>
     */
    private function cast(array $info, ?array $tmdb): array
    {
        if (! empty($tmdb['credits']['cast'])) {
            return collect($tmdb['credits']['cast'])->take(15)->map(fn ($c) => [
                'id' => $c['id'] ?? null,
                'name' => $c['name'] ?? '',
                'character' => $c['character'] ?? '',
                'photo' => TmdbService::image($c['profile_path'] ?? null),
            ])->all();
        }

        // Provider cast is a plain string separated by ",", "،" or double spaces.
        $names = preg_split('/\s*[,،]\s*|\s{2,}/u', trim($info['cast'] ?? ($info['actors'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);

        return collect($names)->map(fn ($n) => trim($n, " .\t"))->filter()->unique()->take(15)
            ->map(fn ($n) => ['id' => null, 'name' => $n, 'character' => '', 'photo' => null])->values()->all();
    }

    private function seasons(array $raw): array
    {
        $seasons = [];
        foreach (($raw['episodes'] ?? []) as $number => $episodes) {
            $seasons[] = [
                'number' => (int) $number,
                'episodes' => collect($episodes)->map(fn ($e) => [
                    'id' => (string) $e['id'],
                    'number' => (int) $e['episode_num'],
                    'title' => $this->episodeTitle($e),
                    'duration' => $this->duration($e['info']['duration'] ?? ''),
                    'resolution' => $this->resolution($e['info']['video']['height'] ?? null),
                ])->sortBy('number')->values()->all(),
            ];
        }

        return collect($seasons)->sortBy('number')->values()->all();
    }

    /** "4K-AR: احلى نصيب - S01E01 - Episode 1" -> "Episode 1" */
    private function episodeTitle(array $episode): string
    {
        $title = preg_replace('/^.*?\s-\s*S\d+E\d+\s*(-\s*)?/i', '', (string) ($episode['title'] ?? ''));

        return trim($title) ?: 'Episode '.$episode['episode_num'];
    }

    /** "01:36:02" -> "1h 36m", "00:42:04" -> "42 min" */
    private function duration(?string $duration): string
    {
        if (! $duration || ! preg_match('/^(\d+):(\d+)/', $duration, $m)) {
            return '';
        }
        [$hours, $minutes] = [(int) $m[1], (int) $m[2]];

        return $hours ? "{$hours}h {$minutes}m" : ($minutes ? "{$minutes} min" : '');
    }

    private function resolution($height): string
    {
        $height = (int) $height;

        return match (true) {
            $height >= 2000 => '4K',
            $height >= 1000 => '1080p',
            $height >= 700 => '720p',
            $height > 0 => 'SD',
            default => '',
        };
    }
}
