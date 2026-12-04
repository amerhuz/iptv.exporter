<?php

namespace App\Support;

/**
 * Progress of a catalogue refresh, shared between the iptv:assets process and the web UI
 * through storage/app/private/refresh-status.json.
 */
class RefreshStatus
{
    /** A run that has not reported anything for this long is considered dead. */
    public const STALE_AFTER = 900;

    /** The last step (TMDB genres) reports every few seconds, so silence there means it died. */
    public const STALE_AFTER_LAST_STEP = 120;

    public static function path(): string
    {
        return storage_path('app/private/refresh-status.json');
    }

    public static function get(): array
    {
        $status = is_file(self::path()) ? json_decode(file_get_contents(self::path()), true) : null;
        $status = is_array($status) ? $status : ['state' => 'idle'];

        $status['age'] = time() - ($status['updated_at'] ?? 0);

        $last_step = ($status['steps'] ?? 0) > 1 && ($status['step'] ?? 0) === $status['steps'];
        if (($status['state'] ?? null) === 'running' && $status['age'] > ($last_step ? self::STALE_AFTER_LAST_STEP : self::STALE_AFTER)) {
            $status['state'] = 'failed';
            $status['message'] = $last_step
                ? 'The catalogue is updated, but fetching movie genres stopped responding. Refresh again (or run php artisan iptv:genres) to continue where it stopped.'
                : 'The refresh stopped responding.';
        }

        return $status;
    }

    public static function running(): bool
    {
        return self::get()['state'] === 'running';
    }

    public static function update(string $state, string $message, int $step = 0, int $steps = 0): void
    {
        $previous = is_file(self::path()) ? (json_decode(file_get_contents(self::path()), true) ?: []) : [];
        $status = [
            'state' => $state,
            'message' => $message,
            'step' => $step,
            'steps' => $steps,
            'started_at' => $state === 'running' && $step <= 1 ? time() : ($previous['started_at'] ?? time()),
            'updated_at' => time(),
        ];
        @mkdir(dirname(self::path()), 0775, true);
        file_put_contents(self::path(), json_encode($status), LOCK_EX);
    }
}
