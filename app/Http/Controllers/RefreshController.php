<?php

namespace App\Http\Controllers;

use App\Support\RefreshStatus;
use Illuminate\Http\Request;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Starts `php artisan iptv:assets --all` (or `iptv:index`) in the background and reports its progress.
 * There is no queue worker, so the command runs as a detached process that outlives the request.
 */
class RefreshController extends Controller
{
    public function start(Request $request)
    {
        if (RefreshStatus::running()) {
            return response()->json(RefreshStatus::get(), 409);
        }

        $command = $request->input('mode') === 'index' ? 'iptv:index' : 'iptv:assets --all';
        RefreshStatus::update('running', 'Starting…', 0, 0);

        $line = sprintf(
            'cd %s && nohup %s artisan %s --no-interaction > %s 2>&1 &',
            escapeshellarg(base_path()),
            escapeshellarg($this->php()),
            $command,
            escapeshellarg(storage_path('logs/refresh.log')),
        );
        Process::fromShellCommandline($line)->setTimeout(10)->run();

        return response()->json(RefreshStatus::get(), 202);
    }

    public function status()
    {
        return response()->json(RefreshStatus::get());
    }

    /** The PHP CLI binary (PHP_BINARY is php-fpm when serving web requests). */
    private function php(): string
    {
        if (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server') {
            return PHP_BINARY;
        }
        // e.g. /usr/local/sbin/php-fpm -> /usr/local/bin/php (official Docker image)
        foreach ([dirname(PHP_BINARY).'/php', dirname(PHP_BINARY, 2).'/bin/php', '/usr/local/bin/php', '/usr/bin/php'] as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return (new PhpExecutableFinder)->find(false) ?: 'php';
    }
}
