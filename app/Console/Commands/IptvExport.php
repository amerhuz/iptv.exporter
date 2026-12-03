<?php

namespace App\Console\Commands;

use App\Enums\DownloaderTypeEnum;
use App\Enums\IptvTypeEnum;
use App\Services\Aria2Service;
use App\Services\CurlFileDownloaderService;
use App\Services\GopeedService;
use App\Services\GuzzleService;
use App\Services\IptvService;
use App\Services\JDownloaderService;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

use function Laravel\Prompts\clear;
use function Laravel\Prompts\confirm;
use function Laravel\Prompts\text;
use function Laravel\Prompts\select;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\pause;
use function Laravel\Prompts\search;
use function Laravel\Prompts\spin;

class IptvExport extends Command
{
    protected $title_type;

    protected $downloader_type;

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
        $this->title_type = select(
            label: 'Choose from the list Series/Movie?',
            options: [IptvTypeEnum::SERIES, IptvTypeEnum::MOVIE],
            default: IptvTypeEnum::SERIES,
        );

        //Identify the path from the selected Type
        $identifier = 'series_id';
        $path = storage_path('app/private/json/series.json');
        if($this->title_type !== IptvTypeEnum::SERIES) {
            $identifier = 'stream_id';
            $path = storage_path('app/private/json/movies.json');
        }

        //Load the JSON file
        try {
            $full_list = collect(json_decode(file_get_contents($path), true));
        } catch (\Exception $e) {
            if (confirm('JSON file not found, Do you want to download it?', true) == true) {
                clear();
                return $this->call('iptv:assets', []);
            }
            return $this->error('Could not continue');
        }

        //Search for the needed title
        $selected_id = search (
            label: "What is the {$this->title_type} title?",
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

        //Get title details
        $response = spin(
            message: 'Fetching response...',
            callback: function () use ($selected_id) {
                try {
                    if ($this->title_type == IptvTypeEnum::SERIES) {
                        return (new IptvService)->getSeriesDetails($selected_id);
                    } else {
                        return (new IptvService)->getMovieDetails($selected_id);
                    }
                } catch(Exception $e) {
                    return $this->error('IPTV Service Error: '.$e->getMessage());
                }
            }
        );

        //Provide the folder title
        $folder_title = Str::trim(text(
            label: 'Use this '.$this->title_type.' title for folder naming:',
            default: data_get($response->json(), 'info.name'), //Default Name
            placeholder: data_get($response->json(), 'info.name'), //Default Name
            required: $this->title_type.' folder title is required.',
            validate: ['title' => 'required|max:255|min:3'],
        ));

        //Selected the downloader
        $this->downloader_type = select(
            label: 'Choose from the downloader available?',
            options: DownloaderTypeEnum::ALL,
            default: DownloaderTypeEnum::GOPEED,
        );

        if ($this->title_type === IptvTypeEnum::SERIES) {
            $all_episodes = true;
            $selected_episode_ids = [];
            $selected_seasons = array_keys($response->json('episodes'));
            if (confirm(label: 'Do you want to download all Season(s)?', default: true) === false) {
                $selected_seasons = multiselect(
                    label: 'Which season(s) to download [Multiselect]?',
                    options: Arr::mapWithKeys($response->json('episodes'), function (array $item, int $key) {
                        return [$key => 'Season ' . $key . ' [' . count($item) . ' Episodes]'];
                    }),
                    required: true
                );
                if (confirm(label: 'Do you want to download all Episode(s)?', default: true) === false) {
                    $all_episodes = false;
                    $episode_list = [];
                    foreach($response->json('episodes') AS $season => $episodes) {
                        if (in_array($season, $selected_seasons)) {
                            foreach($episodes AS $episode) {
                                $episode_list[$episode['id']] = sprintf(
                                    'S%sE%s [%s]',
                                    sprintf("%02d", $episode['season']),
                                    sprintf("%02d", $episode['episode_num']),
                                    ($episode['title']),
                                );
                            }
                        }
                    }
                    $selected_episode_ids = multiselect(
                        label: 'Which episode(s) to download [Multiselect]?',
                        options: array_reverse($episode_list, true), //Sort the episode in reverse order
                        required: true
                    );
                }
            }
            foreach($response->json('episodes') AS $season => $episodes) {
                if(in_array($season, $selected_seasons)) {
                    foreach($episodes AS $episode) {
                        if($all_episodes === true || in_array($episode['id'], $selected_episode_ids) === true) {
                            $url = $this->getFileUrl($episode['id'], $episode['container_extension']);
                            $path = $this->getSeriesPath($folder_title, $episode, data_get($response->json(), 'info.tmdb', 0));
                            $package = $this->getEpisodePackage($folder_title, $episode);
                            $file_name = $package . '.' . $episode['container_extension'];

                            $this->downloadFile($url, $path, $package, $file_name);
                        }
                    }
                }
            }
        } else {
            $url = $this->getFileUrl(data_get($response->json(), 'movie_data.stream_id'), data_get($response->json(), 'movie_data.container_extension'));
            $path = "movies";
            $package = $this->getMoviePackage($folder_title, data_get($response->json(), 'info.tmdb_id', 0));
            $file_name = $this->toLowerWithSpaces($folder_title) . '.' . data_get($response->json(), 'movie_data.container_extension');

            $this->downloadFile($url, $path, $package, $file_name);
        }

        pause('Press ENTER to continue.');
        clear();
    }

    private function downloadFile($url, $path, $package, $file_name)
    {
        switch ($this->downloader_type)
        {
            case DownloaderTypeEnum::GOPEED:
                $gopeed_path = ($this->title_type === IptvTypeEnum::SERIES) ? $path : $path . '/' . $package;
                $results = (new GopeedService)->createTask($url, $file_name, $gopeed_path);
                $this->outputStatus($url, $path . '/' . $package, $file_name, $results);
                break;

            case DownloaderTypeEnum::ARIA2:
                $aria_path = ($this->title_type === IptvTypeEnum::SERIES) ? $path : $path . '/' . $package;
                $results = (new Aria2Service)->createTask($url, $file_name, $aria_path);
                $this->outputStatus($url, $path . '/' . $package, $file_name, $results);
                break;

            case DownloaderTypeEnum::JDOWNLOADER:
                $results = (new JDownloaderService)->addLinks($url, $package, $path);
                $this->outputStatus($url, $path, $package, $results);
                break;

            case DownloaderTypeEnum::GUZZLE:
                $results = (new GuzzleService)->downloadAsync($url, $file_name, $path);
                $this->outputStatus($url, $path, $package, $results);
                break;

            case DownloaderTypeEnum::CURLFILEDOWNLOADER:
                $results = (new CurlFileDownloaderService)->download($url, $file_name, $path);
                $this->outputStatus($url, $path, $package, $results);
                break;

            case DownloaderTypeEnum::TEST:
                $this->outputStatus($url, $path, $package, true);
                break;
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
            'series/%s.[tmdbid-%s]/%s.s%s/',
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

    private function getFileUrl($file_id, $extension)
    {
        return sprintf(
            '%s/%s/%s/%s/%s.%s',
            config('services.iptv.base_url'),
            $this->title_type,
            config('services.iptv.username'),
            config('services.iptv.password'),
            $file_id, $extension
        );
    }
}
