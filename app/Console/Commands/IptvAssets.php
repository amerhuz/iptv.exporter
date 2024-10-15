<?php

namespace App\Console\Commands;

use App\Enums\IptvTypeEnum;
use App\Services\IptvService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

use function Laravel\Prompts\select;

class IptvAssets extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'iptv:assets';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Download IPTV assets Movies and Series JSON files to use it for search.';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $both = "Movies And Series";
        $title_types = select(
            label: 'Choose from the list Series/Movie/Both?',
            options: [$both, IptvTypeEnum::MOVIE, IptvTypeEnum::SERIES],
            default: $both,
        );

        if($title_types === $both){
            $title_types = IptvTypeEnum::MOVIES_SERIES;
        } else {
            $title_types = [$title_types];
        }

        foreach($title_types AS $title_type){
            switch($title_type) {
                case IptvTypeEnum::SERIES:
                    $file = 'json/movies.json';
                    Storage::delete($file);
                    $content = json_encode((new IptvService())->getMovieList()->json(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if (! Storage::put($file, $content)) {
                        return $this->error('JSON contents could not be saved to disk.');
                    }
                    $this->info('Series JSON file created');
                    break;

                case IptvTypeEnum::MOVIE:
                    $file = 'json/series.json';
                    Storage::delete($file);
                    $content = json_encode((new IptvService())->getSeriesList()->json(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if (! Storage::put($file, $content)) {
                        return $this->error('JSON contents could not be saved to disk.');
                    }
                    $this->info('Movies JSON file created');
                    break;
            }
        }
    }
}
