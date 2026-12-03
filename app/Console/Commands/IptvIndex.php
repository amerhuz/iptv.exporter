<?php

namespace App\Console\Commands;

use App\Services\CatalogueIndexer;
use App\Support\RefreshStatus;
use Illuminate\Console\Command;

class IptvIndex extends Command
{
    protected $signature = 'iptv:index';

    protected $description = 'Rebuild the search index from the existing JSON files without downloading them again';

    public function handle()
    {
        RefreshStatus::update('running', 'Rebuilding the search index…', 1, 1);
        try {
            $started = microtime(true);
            $stats = (new CatalogueIndexer)->build(fn ($message) => $this->line($message));
        } catch (\Throwable $e) {
            RefreshStatus::update('failed', $e->getMessage(), 1, 1);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $summary = collect($stats)->map(fn ($s, $type) => "{$s['titles']} {$type} titles in {$s['categories']} categories")->implode(', ');
        RefreshStatus::update('done', "Search index rebuilt: {$summary}", 1, 1);
        $this->info(sprintf('Search index rebuilt in %.1fs: %s', microtime(true) - $started, $summary));

        return self::SUCCESS;
    }
}
