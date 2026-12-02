<?php

namespace App\Console\Commands;

use App\Enums\IptvTypeEnum;
use App\Services\IptvService;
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
            $title_types = IptvTypeEnum::MOVIE_SERIES;
        } else {
            $title_types = [$title_types];
        }

        foreach($title_types AS $title_type){
            switch($title_type) {
                case IptvTypeEnum::SERIES:
                    $file_name = 'series.json';
                    $json_file = (new IptvService())->getSeriesList()->json();
                    $this->saveJsonFile($file_name, $json_file);
                    break;

                case IptvTypeEnum::MOVIE:
                    $file_name = 'movies.json';
                    $json_file = (new IptvService())->getMovieList()->json();
                    $this->saveJsonFile($file_name, $json_file);
                    break;
            }
        }

        pause('Press ENTER to continue.');
        clear();
    }

    private function saveJsonFile($file_name, $json_file)
    {
        $path = 'json/'.$file_name;
        Storage::delete($path);
        $contents = json_encode($json_file, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (! Storage::put($path, $contents)) {
            return $this->error('JSON contents could not be saved to disk.');
        }
        $this->info($file_name.' contents saved successfully');
    }
}
