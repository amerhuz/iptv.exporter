<?php

namespace App\Services;

use App\Enums\DownloaderTypeEnum;
use App\Enums\IptvTypeEnum;

/**
 * Builds Jellyfin-friendly URLs/paths/names for movies and episodes and sends them to a downloader.
 * Shared by the iptv:export console command and the web UI so both name files identically.
 */
class ExportService
{
    private ?JDownloaderService $jdownloader = null;

    /**
     * @param  string  $type  IptvTypeEnum::MOVIE or IptvTypeEnum::SERIES
     * @param  string|null  $root  top-level folder from folders(); null = movies/ or series/
     * @param  string|null  $folder  exact show/movie folder to use (Jellyfin's existing one); null = "title.[tmdbid-N]"
     * @param  array<int, string>  $season_dirs  exact season folders by season number ("" = files go directly in the show folder);
     *                                           seasons not listed get "title.sNN"
     */
    public function __construct(
        private string $type,
        private ?string $root = null,
        private ?string $folder = null,
        private array $season_dirs = [],
    ) {}

    public function type(): string
    {
        return $this->type;
    }

    /**
     * Extra top-level download folders from DOWNLOAD_FOLDERS ("kids,family"), cleaned up.
     * Names with path separators or ".." are dropped so a folder can't escape the downloader's root.
     *
     * @return list<string>
     */
    public static function folders(): array
    {
        $folders = array_map('trim', explode(',', (string) config('services.downloads.folders', '')));

        return array_values(array_unique(array_filter(
            $folders,
            fn ($folder) => $folder !== '' && ! preg_match('#[/\\\\]|\.\.#', $folder),
        )));
    }

    /** The default top-level folder for this type: movies or series. */
    public function defaultRoot(): string
    {
        return $this->type === IptvTypeEnum::SERIES ? 'series' : 'movies';
    }

    /**
     * One download job for a movie, from a get_vod_info response.
     *
     * @return array{url: string, path: string, package: string, file_name: string}
     */
    public function movieJob(array $details, string $folder_title): array
    {
        $extension = data_get($details, 'movie_data.container_extension');

        return [
            'url' => $this->getFileUrl(data_get($details, 'movie_data.stream_id'), $extension),
            'path' => $this->root ?? $this->defaultRoot(),
            'package' => $this->folder ?? $this->getMoviePackage($folder_title, data_get($details, 'info.tmdb_id', 0)),
            'file_name' => $this->toLowerWithSpaces($folder_title).'.'.$extension,
        ];
    }

    /**
     * Download jobs for episodes, from a get_series_info response.
     *
     * @param  array|null  $seasons  season numbers to include; null = all seasons
     * @param  array|null  $episode_ids  episode ids to include; null = every episode of the chosen seasons
     * @return list<array{url: string, path: string, package: string, file_name: string, season: int, episode: int, episode_id: string}>
     */
    public function episodeJobs(array $details, string $folder_title, ?array $seasons = null, ?array $episode_ids = null): array
    {
        $jobs = [];
        $tmdb_id = data_get($details, 'info.tmdb', 0);
        $episode_ids = is_null($episode_ids) ? null : array_map('strval', $episode_ids);
        $seasons = is_null($seasons) ? null : array_map('strval', $seasons);

        foreach (($details['episodes'] ?? []) as $season => $episodes) {
            if (! is_null($seasons) && ! in_array((string) $season, $seasons, true)) {
                continue;
            }
            foreach ($episodes as $episode) {
                if (! is_null($episode_ids) && ! in_array((string) $episode['id'], $episode_ids, true)) {
                    continue;
                }
                $package = $this->getEpisodePackage($folder_title, $episode);
                $jobs[] = [
                    'url' => $this->getFileUrl($episode['id'], $episode['container_extension']),
                    'path' => $this->getSeriesPath($folder_title, $episode, $tmdb_id),
                    'package' => $package,
                    'file_name' => $package.'.'.$episode['container_extension'],
                    'season' => (int) $episode['season'],
                    'episode' => (int) $episode['episode_num'],
                    'episode_id' => (string) $episode['id'],
                ];
            }
        }

        return $jobs;
    }

    /**
     * The folder + file a job ends up in, relative to the downloader's root (for previews).
     */
    public function targetPath(array $job): string
    {
        $folder = $this->type === IptvTypeEnum::SERIES
            ? rtrim($job['path'], '/')
            : $job['path'].'/'.$job['package'];

        return $folder.'/'.$job['file_name'];
    }

    /**
     * Send one job to a downloader.
     *
     * Returns what the console prints (url/path/package differ per downloader, as before) and whether it succeeded.
     *
     * @return array{url: string, path: string, package: string, ok: bool}
     */
    public function send(string $downloader, array $job): array
    {
        ['url' => $url, 'path' => $path, 'package' => $package, 'file_name' => $file_name] = $job;
        $is_series = $this->type === IptvTypeEnum::SERIES;

        switch ($downloader) {
            case DownloaderTypeEnum::GOPEED:
                $results = (new GopeedService)->createTask($url, $file_name, $is_series ? $path : $path.'/'.$package, ['type' => $this->type]);

                return $this->status($url, $path.'/'.$package, $file_name, $results);

            case DownloaderTypeEnum::ARIA2:
                $results = (new Aria2Service)->createTask($url, $file_name, $is_series ? $path : $path.'/'.$package);

                return $this->status($url, $path.'/'.$package, $file_name, $results);

            case DownloaderTypeEnum::JDOWNLOADER:
                // The constructor logs in, so reuse one instance for a whole season.
                $this->jdownloader ??= new JDownloaderService;
                $results = $this->jdownloader->addLinks($url, $package, $path);

                return $this->status($url, $path, $package, $results);

            case DownloaderTypeEnum::GUZZLE:
                $results = (new GuzzleService)->downloadAsync($url, $file_name, $path);

                return $this->status($url, $path, $package, $results);

            case DownloaderTypeEnum::CURLFILEDOWNLOADER:
                $results = (new CurlFileDownloaderService)->download($url, $file_name, $path);

                return $this->status($url, $path, $package, $results);

            case DownloaderTypeEnum::TEST:
                return $this->status($url, $path, $package, true);
        }

        throw new \InvalidArgumentException("Unknown downloader [{$downloader}].");
    }

    private function status($url, $path, $package, $results): array
    {
        return ['url' => $url, 'path' => $path, 'package' => $package, 'ok' => $results !== false];
    }

    public function toLowerWithSpaces($name): string
    {
        return strtolower(str_replace(' ', '.', $name));
    }

    public function getMoviePackage($title, $tmdb_id): string
    {
        return sprintf('%s.[tmdbid-%s]', $this->toLowerWithSpaces($title), $tmdb_id);
    }

    public function getSeriesPath($title, $episode, $tmdb_id): string
    {
        $show = $this->folder ?? sprintf('%s.[tmdbid-%s]', $this->toLowerWithSpaces($title), $tmdb_id);
        $season = $this->season_dirs[(int) $episode['season']]
            ?? sprintf('%s.s%02d', $this->toLowerWithSpaces($title), $episode['season']);

        return ($this->root ?? $this->defaultRoot()).'/'.$show.'/'.($season === '' ? '' : $season.'/');
    }

    public function getEpisodePackage($title, $episode): string
    {
        return sprintf(
            '%s.S%sE%s',
            $this->toLowerWithSpaces($title),
            sprintf('%02d', $episode['season']),
            sprintf('%02d', $episode['episode_num'])
        );
    }

    public function getFileUrl($file_id, $extension): string
    {
        return sprintf(
            '%s/%s/%s/%s/%s.%s',
            config('services.iptv.base_url'),
            $this->type,
            config('services.iptv.username'),
            config('services.iptv.password'),
            $file_id, $extension
        );
    }
}
