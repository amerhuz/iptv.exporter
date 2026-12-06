<?php

namespace App\Http\Controllers;

use App\Enums\DownloaderTypeEnum;
use App\Enums\IptvTypeEnum;
use App\Services\ExportService;
use App\Services\TitleDetails;
use App\Support\TitleName;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The download panel: preview (name check + file list), then send to a downloader.
 */
class DownloadController extends Controller
{
    public function __construct(private TitleDetails $details) {}

    public function preview(Request $request)
    {
        $data = $this->validateTarget($request);
        $title = $this->details->load($data['type'], (int) $data['id']);
        $suggestions = $this->details->suggestions($title);

        // Already in Jellyfin: the files go into Jellyfin's folder, and the panel shows it locked.
        $locked = $this->locked($data);
        $jellyfin_hint = null;
        if ($locked && ! $locked['root_known']) {
            $where = $locked['jellyfin_root'] !== '' ? "\"{$locked['jellyfin_root']}/\"" : 'a folder';
            $jellyfin_hint = "Jellyfin keeps this title in {$where}, which isn't one of the download folders, so files go to \"{$locked['root']}/{$locked['folder']}/\".";
        }
        $folder = $locked ? $locked['title'] : (trim((string) ($data['folder_title'] ?? '')) ?: $this->details->defaultFolder($title));
        [$exporter, $jobs] = $this->jobs($data, $folder);

        return response()->json([
            'title' => $title['title'],
            'summary' => $this->summary($data, $jobs),
            'folder' => $folder,
            'arabic' => TitleName::hasArabic($folder),
            'suggestions' => $suggestions,
            'jellyfin_hint' => $jellyfin_hint,
            'locked' => $locked ? [
                'folder' => $locked['folder'],
                'root' => $locked['root'],
                'season_dirs' => (object) $locked['season_dirs'],
            ] : null,
            'files' => array_map(fn ($job) => $exporter->targetPath($job), $jobs),
            'downloaders' => [...array_values(array_diff(DownloaderTypeEnum::ALL, [DownloaderTypeEnum::TEST])), DownloaderTypeEnum::TEST],
            'downloader' => $this->defaultDownloader(),
            'folders' => ExportService::folders(),
            'default_root' => $exporter->defaultRoot(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateTarget($request, sending: true);
        $locked = $this->locked($data);
        $folder = $locked ? $locked['title'] : trim($data['folder_title']);
        [$exporter, $jobs] = $this->jobs($data, $folder);
        if (! $jobs) {
            return response()->json(['message' => 'Nothing to download.'], 422);
        }

        set_time_limit(600);
        $results = [];
        foreach ($jobs as $job) {
            try {
                $result = $exporter->send($data['downloader'], $job);
                $results[] = ['file' => $exporter->targetPath($job), 'ok' => $result['ok']];
            } catch (\Throwable $e) {
                report($e);
                $results[] = ['file' => $exporter->targetPath($job), 'ok' => false, 'error' => $e->getMessage()];
            }
        }
        $failed = count(array_filter($results, fn ($r) => ! $r['ok']));

        return response()->json([
            'downloader' => $data['downloader'],
            'results' => $results,
            'sent' => count($results) - $failed,
            'failed' => $failed,
        ], $failed === count($results) ? 502 : 200);
    }

    private function validateTarget(Request $request, bool $sending = false): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(IptvTypeEnum::MOVIE_SERIES)],
            'id' => ['required', 'integer', 'min:1'],
            'scope' => ['required', Rule::in(['movie', 'series', 'season', 'episode', 'selection'])],
            'season' => ['required_if:scope,season', 'nullable', 'integer'],
            'episode_id' => ['required_if:scope,episode', 'nullable'],
            'episode_ids' => ['required_if:scope,selection', 'array', 'min:1', 'max:5000'],
            'episode_ids.*' => ['distinct'],
            // Ignored (and not checked) when the title is locked to its Jellyfin folder
            'folder_title' => ['exclude_with:jellyfin', $sending ? 'required' : 'nullable', 'string', 'min:2', 'max:200',
                function ($attribute, $value, $fail) {
                    if ($problem = $this->nameProblem((string) $value)) {
                        $fail($problem);
                    }
                },
            ],
            // From "Check Jellyfin" (JellyfinController): Jellyfin's folder for this title
            'jellyfin' => ['nullable', 'array:folder,title,root,root_known,season_dirs,path'],
            'jellyfin.folder' => ['required_with:jellyfin', 'string', 'max:255', $this->safeFolder(...)],
            'jellyfin.title' => ['required_with:jellyfin', 'string', 'max:255', $this->safeFolder(...)],
            'jellyfin.root' => ['nullable', 'string', 'max:255'],
            'jellyfin.season_dirs' => ['nullable', 'array'],
            'jellyfin.season_dirs.*' => ['nullable', 'string', 'max:255', $this->safeFolder(...)],
            'downloader' => [$sending ? 'required' : 'nullable', Rule::in(DownloaderTypeEnum::ALL)],
            'root' => ['exclude_with:jellyfin', 'nullable', 'string', Rule::in(ExportService::folders())],
        ]);
    }

    /**
     * @return array{0: ExportService, 1: list<array>}
     */
    private function jobs(array $data, string $folder): array
    {
        $locked = $this->locked($data);
        $exporter = $locked
            ? new ExportService($data['type'], $locked['root'], $locked['folder'], $locked['season_dirs'])
            : new ExportService($data['type'], ($data['root'] ?? null) ?: null);
        $raw = $this->details->raw($data['type'], (int) $data['id']);

        if ($data['type'] === IptvTypeEnum::MOVIE) {
            return [$exporter, [$exporter->movieJob($raw, $folder)]];
        }

        $jobs = match ($data['scope']) {
            'season' => $exporter->episodeJobs($raw, $folder, [$data['season']]),
            'episode' => $exporter->episodeJobs($raw, $folder, null, [$data['episode_id']]),
            'selection' => $exporter->episodeJobs($raw, $folder, null, $data['episode_ids']),
            default => $exporter->episodeJobs($raw, $folder),
        };

        return [$exporter, $jobs];
    }

    private function summary(array $data, array $jobs): string
    {
        $count = count($jobs);

        return match ($data['scope']) {
            'movie' => 'Movie',
            'series' => "Full series · {$count} ".Str::plural('episode', $count),
            'season' => "Season {$data['season']} · {$count} ".Str::plural('episode', $count),
            'selection' => "{$count} selected ".Str::plural('episode', $count).' · '.$this->episodeRanges($jobs),
            default => 'One episode',
        };
    }

    /** "S01 E05–E09 · S02 E01, E03" */
    private function episodeRanges(array $jobs): string
    {
        $by_season = [];
        foreach ($jobs as $job) {
            $by_season[$job['season']][] = $job['episode'];
        }
        ksort($by_season);

        $parts = [];
        foreach ($by_season as $season => $episodes) {
            sort($episodes);
            $runs = [];
            foreach ($episodes as $episode) {
                $last = array_key_last($runs);
                if ($last !== null && $runs[$last][1] === $episode - 1) {
                    $runs[$last][1] = $episode;
                } else {
                    $runs[] = [$episode, $episode];
                }
            }
            $parts[] = sprintf('S%02d ', $season).implode(', ', array_map(
                fn ($run) => $run[0] === $run[1] ? sprintf('E%02d', $run[0]) : sprintf('E%02d–E%02d', ...$run),
                $runs,
            ));
        }

        return implode(' · ', $parts);
    }

    /**
     * The Jellyfin folder to lock this download to, or null. The root is Jellyfin's parent folder when that is a
     * download folder (series/movies or DOWNLOAD_FOLDERS), otherwise the default.
     *
     * @return array{folder: string, title: string, root: string, jellyfin_root: string, root_known: bool, season_dirs: array<int, string>}|null
     */
    private function locked(array $data): ?array
    {
        $jellyfin = $data['jellyfin'] ?? null;
        if (! $jellyfin) {
            return null;
        }
        $default = (new ExportService($data['type']))->defaultRoot();
        $jellyfin_root = (string) ($jellyfin['root'] ?? '');
        $root_known = in_array($jellyfin_root, [$default, ...ExportService::folders()], true);
        $season_dirs = [];
        foreach ($jellyfin['season_dirs'] ?? [] as $season => $dir) {
            $season_dirs[(int) $season] = (string) $dir; // "" (sent as null) = files directly in the show folder
        }

        return [
            'folder' => $jellyfin['folder'],
            'title' => $jellyfin['title'],
            'root' => $root_known ? $jellyfin_root : $default,
            'jellyfin_root' => $jellyfin_root,
            'root_known' => $root_known,
            'season_dirs' => $season_dirs,
        ];
    }

    /** One folder name from Jellyfin: no path separators, no "..". */
    private function safeFolder(string $attribute, mixed $value, \Closure $fail): void
    {
        if (is_string($value) && (preg_match('#[/\\\\]#', $value) || str_contains($value, '..') || trim($value) !== $value)) {
            $fail('Invalid Jellyfin folder name.');
        }
    }

    private function nameProblem(string $name): ?string
    {
        if (TitleName::hasArabic($name)) {
            return 'The name has Arabic letters. Use an English name.';
        }
        if (preg_match('#[/\\\\:*?"<>|]#', $name)) {
            return 'The name cannot contain / \\ : * ? " < > |';
        }

        return null;
    }

    private function defaultDownloader(): string
    {
        $configured = config('services.web.default_downloader');

        return in_array($configured, DownloaderTypeEnum::ALL, true) ? $configured : DownloaderTypeEnum::GOPEED;
    }
}
