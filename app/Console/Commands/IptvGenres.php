<?php

namespace App\Console\Commands;

use App\Enums\IptvTypeEnum;
use App\Services\Catalogue;
use App\Services\CatalogueIndexer;
use App\Services\TmdbGenres;
use App\Services\TmdbService;
use App\Support\RefreshStatus;
use Illuminate\Console\Command;

/**
 * movies.json has no genres, so they come from TMDB: one request per movie TMDB id, about 40 per second,
 * stored in storage/app/private/tmdb.sqlite. Only ids not fetched before are requested, and a stopped run
 * resumes where it left off. The catalogue index is rebuilt afterwards so the genre pages pick them up.
 */
class IptvGenres extends Command
{
    protected $signature = 'iptv:genres
        {--limit=0 : Fetch at most this many movies (0 = all)}
        {--status : Report progress to the web UI (used by iptv:assets)}
        {--step=0 : Progress step number (with --status)}
        {--steps=0 : Total progress steps (with --status)}';

    protected $description = 'Fetch movie genres from TMDB for movies not fetched before, then rebuild the search index.';

    private const BATCH = 40;

    /** Stay under TMDB's rate limit (~50 requests/second). */
    private const MIN_BATCH_SECONDS = 1.0;

    public function handle(Catalogue $catalogue, TmdbService $tmdb, TmdbGenres $store): int
    {
        if (! $tmdb->enabled()) {
            $this->warn('TMDB_API_KEY is not set: movie genres are skipped.');

            return self::SUCCESS;
        }
        if (! $catalogue->ready()) {
            $this->error('There is no catalogue index yet. Run php artisan iptv:assets first.');

            return self::FAILURE;
        }

        $store->ensureSchema();
        $ids = $store->unknown(IptvTypeEnum::MOVIE, $catalogue->movieTmdbIds());
        if ($limit = (int) $this->option('limit')) {
            $ids = array_slice($ids, 0, $limit);
        }
        $total = count($ids);
        if ($total === 0) {
            $this->info('All movie genres are already fetched.');

            return self::SUCCESS;
        }

        $this->info("Fetching genres for {$total} movies from TMDB…");
        $done = 0;
        $started = microtime(true);
        $queue = $ids;
        $failures = 0;
        while ($queue) {
            $batch = array_splice($queue, 0, self::BATCH);
            $t = microtime(true);
            $result = $tmdb->movieGenres($batch);
            $store->store(IptvTypeEnum::MOVIE, $result['genres']);
            $done += count($result['genres']);

            if ($result['retry']) {
                // Rate limited or a network hiccup: wait, then try those ids again (give up after many failures).
                $failures += count($result['retry']);
                if ($failures > 500) {
                    $this->warn('TMDB keeps failing; stopping. Run iptv:genres again later to continue.');
                    break;
                }
                array_push($queue, ...$result['retry']);
                sleep(2);
            }
            $this->report($done, $total, $started);
            $elapsed = microtime(true) - $t;
            if ($elapsed < self::MIN_BATCH_SECONDS) {
                usleep((int) ((self::MIN_BATCH_SECONDS - $elapsed) * 1_000_000));
            }
        }
        $this->newLine();

        $this->status('Adding genres to the search index…');
        (new CatalogueIndexer)->build();
        $this->info(sprintf('Done: %d movies in %d s.', $done, microtime(true) - $started));

        return self::SUCCESS;
    }

    private function report(int $done, int $total, float $started): void
    {
        $this->output->write(sprintf("\r  %s / %s", number_format($done), number_format($total)));
        $rate = $done / max(1, microtime(true) - $started);
        $left = (int) (($total - $done) / max($rate, 0.1) / 60);
        $this->status(sprintf('Fetching movie genres from TMDB: %s / %s (about %d min left). The catalogue is already usable.',
            number_format($done), number_format($total), $left));
    }

    private function status(string $message): void
    {
        if ($this->option('status')) {
            RefreshStatus::update('running', $message, (int) $this->option('step'), (int) $this->option('steps'));
        }
    }
}
