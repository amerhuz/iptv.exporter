<?php

namespace Tests\Fixtures;

/**
 * GET /api/v1/tasks responses, shaped like Gopeed's (pkg/download/model.go Task, wrapped in {code, msg, data}).
 */
class Gopeed
{
    public static function tasksResponse(): array
    {
        return ['code' => 0, 'msg' => '', 'data' => [
            self::task('t1', 'the.ark.S01E01.mkv', '/downloads/series/the.ark.[tmdbid-47663]/the.ark.s01/', 'done', 1_000, 1_000, 0, ['app' => 'iptv-exporter', 'type' => 'series'], doneAt: '2026-12-04T10:00:00Z'),
            self::task('t2', 'the.ark.S01E02.mkv', '/downloads/series/the.ark.[tmdbid-47663]/the.ark.s01/', 'running', 2_000, 500, 250, ['app' => 'iptv-exporter', 'type' => 'series']),
            self::task('t3', 'bluey.S02E03.mkv', '/downloads/kids/bluey.[tmdbid-82728]/bluey.s02/', 'pause', 3_000, 100, 0, ['app' => 'iptv-exporter', 'type' => 'series']),
            self::task('t4', 'noel.mkv', '/downloads/family/noel.[tmdbid-609242]', 'error', 4_000, 1_200, 0, ['app' => 'iptv-exporter', 'type' => 'movie']),
            // Added by hand in Gopeed, or before tagging existed: not shown
            self::task('t5', 'ubuntu.iso', '/downloads', 'running', 5_000, 10, 99, null),
            self::task('t6', 'other.mkv', '/downloads/movies/other', 'done', 6_000, 6_000, 0, ['app' => 'something-else']),
        ]];
    }

    private static function task(string $id, string $name, string $path, string $status, int $size, int $downloaded, int $speed, ?array $labels, ?string $doneAt = null): array
    {
        return [
            'id' => $id,
            'protocol' => 'http',
            'name' => $name,
            'meta' => [
                'req' => ['url' => "http://iptv.test/series/user/pass/{$id}.mkv", 'extra' => null, 'labels' => $labels, 'proxy' => null],
                'opts' => ['name' => $name, 'path' => $path, 'selectFiles' => [], 'extra' => ['connections' => 1]],
                'res' => ['name' => '', 'size' => $size, 'range' => true, 'files' => [], 'hash' => ''],
            ],
            'status' => $status,
            'uploading' => false,
            'progress' => ['used' => 1_000_000_000, 'speed' => $speed, 'downloaded' => $downloaded, 'uploadSpeed' => 0, 'uploaded' => 0],
            'createdAt' => '2026-12-04T09:00:00Z',
            'updatedAt' => '2026-12-04T11:00:00Z',
            'doneAt' => $doneAt,
        ];
    }
}
