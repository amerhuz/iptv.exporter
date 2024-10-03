<?php

namespace App\Console\Commands;

use App\Enums\IptvTypeEnum;
use App\Services\IptvService;
use App\Services\JDownloaderService;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use function Laravel\Prompts\confirm;
use function Laravel\Prompts\text;
use function Laravel\Prompts\select;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\search;

class IptvExport extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'iptv:export';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Search on Movie/Series and download it';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        //Selected the needed type
        $title_type = select(
            label: 'Choose from the list Series/Movie?',
            options: [IptvTypeEnum::SERIES, IptvTypeEnum::MOVIE],
            default: IptvTypeEnum::SERIES,
        );

        $identifier = 'series_id';
        $path = storage_path('series/list.json');
        if($title_type !== IptvTypeEnum::SERIES) {
            $identifier = 'stream_id';
            $path = storage_path('movies/list.json');
        }
        $full_list = collect(json_decode(file_get_contents($path), true));

        //Search
        $selected_id = search (
            label: "What is the {$title_type} title?",
            options: function (string $title) use ($full_list, $identifier) {
                if(strlen($title) > 0) {
                    return $full_list->filter(function ($item, int $key) use ($title) {
                        return str_contains(strtolower($item['name']), strtolower($title));
                    })->pluck('name', $identifier)->all();
                }
                return [];
            },
            scroll: 10
        );

        try {
            if ($title_type == IptvTypeEnum::SERIES) {
                $response = (new IptvService)->getSeriesDetails($selected_id);
            } else {
                $response = (new IptvService)->getMovieDetails($selected_id);
            }
        } catch(Exception $e) {
            return $this->error('IPTV Service Error: '.$e->getMessage());
        }

        //Provide the folder title
        $folder_title = Str::trim(text(
            label: 'Use this '.$title_type.' title for folder naming:',
            default: data_get($response->json(), 'info.name'), //Default Name
            placeholder: data_get($response->json(), 'info.name'), //Default Name
            required: $title_type.' folder title is required.',
            validate: ['title' => 'required|max:255|min:3'],
        ));

        if ($title_type === IptvTypeEnum::SERIES) {
            $selected_seasons = array_keys($response->json('episodes'));
            if (confirm(label: 'Do you want to download all Season(s)?', default: true) === false) {
                $selected_seasons = multiselect(
                    label: 'Which season(s) to download [Multiselect]?',
                    options: Arr::mapWithKeys($response->json('episodes'), function (array $item, int $key) {
                        return [$key => 'Season ' . $key . ' [' . count($item) . ' Episodes]'];
                    }),
                    required: true
                );
            }
            foreach($response->json('episodes') AS $season => $episodes) {
                if(in_array($season, $selected_seasons)) {
                    foreach($episodes AS $episode) {
                        $path = $this->getSeriesPath($folder_title, $episode, data_get($response->json(), 'info.tmdb', 0));
                        $package = $this->getEpisodePackage($folder_title, $episode);
                        $url = $this->getFileUrl($title_type, $episode['id'], $episode['container_extension']);
                        $results = (new JDownloaderService)->addLinks($url, $package, $path);
                        $this->outputStatus($url, $path, $package, $results);
                    }
                }
            }
        } else {
            $path = "/output/movies/";
            $package = $this->getMoviePackage($folder_title, data_get($response->json(), 'info.tmdb_id', 0));
            $url = $this->getFileUrl($title_type, data_get($response->json(), 'movie_data.stream_id'), data_get($response->json(), 'movie_data.container_extension'));
            $results = (new JDownloaderService)->addLinks($url, $package, $path);
            $this->outputStatus($url, $path, $package, $results);
        }
    }

    private function outputStatus($url, $path, $package, $results)
    {
        //line, info, comment, question, warn, and error
        $this->line("URL: {$url}");
        $this->line("Path: {$path}");
        $this->warn("Package: {$package}");
        if ($results === false) {
            $this->error('An Error Happened!');
        } else {
            $this->info('Successfully Added');
        }
    }

    private function toLowerWithSpaces($name)
    {
        return strtolower(str_replace(' ', '.', $name));
    }

    private function getMoviePackage($title, $tmdb_id)
    {
        return sprintf('%s.[tmdbid-%s]', $this->toLowerWithSpaces($title), $tmdb_id);
    }

    private function getSeriesPath($title, $episode, $tmdb_id)
    {
        return sprintf(
            '/output/series/%s.[tmdbid-%s]/%s.s%s/',
            $this->toLowerWithSpaces($title), $tmdb_id,
            $this->toLowerWithSpaces($title), sprintf("%02d", $episode['season']),
        );
    }

    private function getEpisodePackage($title, $episode)
    {
        return sprintf(
            '%s.S%sE%s',
            $this->toLowerWithSpaces($title),
            sprintf("%02d", $episode['season']),
            sprintf("%02d", $episode['episode_num'])
        );
    }

    private function getFileUrl($title_type, $file_id, $extension)
    {
        return sprintf(
            '%s/%s/%s/%s/%s.%s',
            config('services.iptv.base_url'),
            $title_type,
            config('services.iptv.username'),
            config('services.iptv.password'),
            $file_id, $extension
        );
    }
}
