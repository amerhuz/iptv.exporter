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
            'summary' => $this->summary($data, count($jobs)),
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
            'scope' => ['required', Rule::in(['movie', 'series', 'season', 'episode'])],
            'season' => ['required_if:scope,season', 'nullable', 'integer'],
            'episode_id' => ['required_if:scope,episode', 'nullable'],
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
            default => $exporter->episodeJobs($raw, $folder),
        };

        return [$exporter, $jobs];
    }

    private function summary(array $data, int $count): string
    {
        return match ($data['scope']) {
            'movie' => 'Movie',
            'series' => "Full series · {$count} ".Str::plural('episode', $count),
            'season' => "Season {$data['season']} · {$count} ".Str::plural('episode', $count),
            default => 'One episode',
        };
    }

    private function defaultDownloader(): string
    {
        $configured = config('services.web.default_downloader');

        return in_array($configured, DownloaderTypeEnum::ALL, true) ? $configured : DownloaderTypeEnum::GOPEED;
    }
}
