<?php

namespace App\Http\Controllers;

use App\Services\GopeedService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The Downloads page: what IPTV Exporter sent to Gopeed (tasks labelled app=iptv-exporter), view only.
 */
class DownloadsController extends Controller
{
    public function index()
    {
        return view('downloads.index');
    }

    /** Polled by the page and the header badge. */
    public function data()
    {
        try {
            $tasks = array_map(fn (array $task) => $this->present($task), (new GopeedService)->listTasks());
        } catch (\RuntimeException $e) {
            report($e);

            return response()->json(['message' => $e->getMessage()], 502);
        }
        usort($tasks, fn ($a, $b) => $b['updated_at'] <=> $a['updated_at']);

        $count = fn (string $bucket) => count(array_filter($tasks, fn ($t) => $t['bucket'] === $bucket));

        return response()->json([
            'tasks' => $tasks,
            'counts' => [
                'active' => $count('active'),
                'done' => $count('done'),
                'failed' => $count('failed'),
                'downloading' => count(array_filter($tasks, fn ($t) => $t['status'] === 'running')),
            ],
        ]);
    }

    /**
     * One Gopeed task, trimmed to what the page shows. The folder is made relative to GOPEED_DEFAULT_PATH:
     * movies → "movies/title.[tmdbid-N]", series → "series/title.[tmdbid-N]/title.sNN" (or a DOWNLOAD_FOLDERS root).
     */
    private function present(array $task): array
    {
        $status = (string) ($task['status'] ?? '');
        $folder = trim((string) data_get($task, 'meta.opts.path', ''), '/');
        $base = trim((string) config('services.gopeed.default_path'), '/');
        if ($base !== '' && Str::startsWith($folder, $base.'/')) {
            $folder = Str::after($folder, $base.'/');
        }
        $parts = explode('/', $folder);
        $is_series = data_get($task, 'meta.req.labels.type') === 'series';
        $size = (int) data_get($task, 'meta.res.size', 0);
        $downloaded = (int) data_get($task, 'progress.downloaded', 0);

        return [
            'id' => (string) ($task['id'] ?? ''),
            'name' => (string) ($task['name'] ?? basename((string) data_get($task, 'meta.req.url'))),
            'folder' => $folder,
            'root' => $parts[0] ?? '',
            // Series episodes are grouped under the show folder; movies stand alone
            'group' => $is_series && count($parts) >= 2 ? $parts[1] : null,
            'season' => $is_series && preg_match('/\.s(\d+)$/i', end($parts), $m) ? (int) $m[1] : null,
            'status' => $status,
            'bucket' => match ($status) {
                'done' => 'done',
                'error' => 'failed',
                default => 'active', // running, ready, wait, pause
            },
            'size' => $status === 'done' ? max($size, $downloaded) : $size,
            'downloaded' => $status === 'done' ? max($size, $downloaded) : $downloaded,
            'speed' => $status === 'running' ? (int) data_get($task, 'progress.speed', 0) : 0,
            'updated_at' => $this->ms($task['updatedAt'] ?? null),
            'done_at' => $this->ms($task['doneAt'] ?? null),
        ];
    }

    private function ms(?string $time): ?int
    {
        return $time ? Carbon::parse($time)->getTimestampMs() : null;
    }
}
