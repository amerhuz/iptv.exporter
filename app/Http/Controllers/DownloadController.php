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
        $folder = trim((string) ($data['folder_title'] ?? '')) ?: $this->details->defaultFolder($title);
        [$exporter, $jobs] = $this->jobs($data, $folder);

        return response()->json([
            'title' => $title['title'],
            'summary' => $this->summary($data, $jobs),
            'folder' => $folder,
            'arabic' => TitleName::hasArabic($folder),
            'suggestions' => $this->details->suggestions($title),
            'files' => array_map(fn ($job) => $exporter->targetPath($job), $jobs),
            'downloaders' => [...array_values(array_diff(DownloaderTypeEnum::ALL, [DownloaderTypeEnum::TEST])), DownloaderTypeEnum::TEST],
            'downloader' => $this->defaultDownloader(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateTarget($request, sending: true);
        $folder = trim($data['folder_title']);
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
            'folder_title' => [$sending ? 'required' : 'nullable', 'string', 'min:2', 'max:200',
                function ($attribute, $value, $fail) {
                    if (TitleName::hasArabic($value)) {
                        $fail('The name has Arabic letters. Use an English name.');
                    }
                    if (preg_match('#[/\\\\:*?"<>|]#', (string) $value)) {
                        $fail('The name cannot contain / \\ : * ? " < > |');
                    }
                },
            ],
            'downloader' => [$sending ? 'required' : 'nullable', Rule::in(DownloaderTypeEnum::ALL)],
        ]);
    }

    /**
     * @return array{0: ExportService, 1: list<array>}
     */
    private function jobs(array $data, string $folder): array
    {
        $exporter = new ExportService($data['type']);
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

    private function defaultDownloader(): string
    {
        $configured = config('services.web.default_downloader');

        return in_array($configured, DownloaderTypeEnum::ALL, true) ? $configured : DownloaderTypeEnum::GOPEED;
    }
}
