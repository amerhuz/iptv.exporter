<?php

namespace App\Console\Commands;

use App\Enums\IptvTypeEnum;
use App\Services\CatalogueIndexer;
use App\Services\IptvService;
use App\Support\RefreshStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

use function Laravel\Prompts\clear;
use function Laravel\Prompts\pause;
use function Laravel\Prompts\select;

class IptvAssets extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'iptv:assets {--all : Fetch movies and series without prompting (used by the web UI)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Download IPTV assets Movies and Series JSON files (and their categories) to use it for search.';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $interactive = ! $this->option('all') && $this->input->isInteractive();

        $title_types = IptvTypeEnum::MOVIE_SERIES;
        if ($interactive) {
            $both = 'Movies And Series';
            $choice = select(
                label: 'Choose from the list Series/Movie/Both?',
                options: [$both, IptvTypeEnum::MOVIE, IptvTypeEnum::SERIES],
                default: $both,
            );
            $title_types = $choice === $both ? IptvTypeEnum::MOVIE_SERIES : [$choice];
        }

        // Download lists + categories, build the index, then the (optional) TMDB genre step.
        $steps = count($title_types) * 2 + 2;
        $step = 0;
        $iptv = new IptvService;

        try {
            foreach ($title_types as $title_type) {
                $files = CatalogueIndexer::FILES[$title_type];
                $label = $title_type === IptvTypeEnum::MOVIE ? 'movies' : 'series';

                RefreshStatus::update('running', "Downloading {$label} list…", ++$step, $steps);
                $list = $title_type === IptvTypeEnum::MOVIE ? $iptv->getMovieList() : $iptv->getSeriesList();
                $this->saveJsonFile($files['titles'], $list->json());
                unset($list);

                RefreshStatus::update('running', "Downloading {$label} categories…", ++$step, $steps);
                $categories = $title_type === IptvTypeEnum::MOVIE ? $iptv->getMovieCategoriesList() : $iptv->getSeriesCategoriesList();
                $this->saveJsonFile($files['categories'], $categories->json());
            }

            RefreshStatus::update('running', 'Rebuilding the search index…', ++$step, $steps);
            $stats = (new CatalogueIndexer)->build(fn ($message) => $this->line($message));
            $summary = collect($stats)->map(fn ($s, $type) => "{$s['titles']} {$type} titles in {$s['categories']} categories")->implode(', ');
            $this->info("Search index rebuilt: {$summary}");

            // The new index is live now; movie genres from TMDB come last and can take a while on the first run.
            if (in_array(IptvTypeEnum::MOVIE, $title_types, true)) {
                RefreshStatus::update('running', 'Fetching movie genres from TMDB…', ++$step, $steps);
                if ($this->call('iptv:genres', ['--status' => true, '--step' => $step, '--steps' => $steps]) !== self::SUCCESS) {
                    return self::FAILURE; // iptv:genres already reported why; the new index is live
                }
            }
            RefreshStatus::update('done', "Catalogue updated: {$summary}", $steps, $steps);
        } catch (\Throwable $e) {
            RefreshStatus::update('failed', $e->getMessage(), $step, $steps);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($interactive) {
            pause('Press ENTER to continue.');
            clear();
        }

        return self::SUCCESS;
    }

    private function saveJsonFile($path, $json_file)
    {
        if (! is_array($json_file)) {
            throw new \RuntimeException("The IPTV provider returned an invalid response for {$path}.");
        }
        $contents = json_encode($json_file, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (! Storage::put($path, $contents)) {
            throw new \RuntimeException("{$path} could not be saved to disk.");
        }
        $this->info(basename($path).' contents saved successfully');
    }
}
