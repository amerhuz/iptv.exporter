<?php

namespace App\Console\Commands;

use App\Enums\DownloaderTypeEnum;
use App\Enums\IptvTypeEnum;
use App\Services\ExportService;
use App\Services\IptvService;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

use function Laravel\Prompts\clear;
use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\pause;
use function Laravel\Prompts\search;
use function Laravel\Prompts\select;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\text;

class IptvExport extends Command
{
    protected $title_type;

    protected $downloader_type;

    protected ExportService $exporter;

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
        // Selected the needed type
        $this->title_type = select(
            label: 'Choose from the list Series/Movie?',
            options: [IptvTypeEnum::SERIES, IptvTypeEnum::MOVIE],
            default: IptvTypeEnum::SERIES,
        );

        // Identify the path from the selected Type
        $identifier = 'series_id';
        $path = storage_path('app/private/json/series.json');
        if ($this->title_type !== IptvTypeEnum::SERIES) {
            $identifier = 'stream_id';
            $path = storage_path('app/private/json/movies.json');
        }

        // Load the JSON file
        try {
            $full_list = collect(json_decode(file_get_contents($path), true));
        } catch (\Exception $e) {
            if (confirm('JSON file not found, Do you want to download it?', true) == true) {
                clear();

                return $this->call('iptv:assets', []);
            }

            return $this->error('Could not continue');
        }

        // Search for the needed title
        $selected_id = search(
            label: "What is the {$this->title_type} title?",
            options: function (string $title) use ($full_list, $identifier) {
                if (strlen($title) > 0) {
                    return $full_list->filter(function ($item, int $key) use ($title) {
                        return str_contains(strtolower($item['name']), strtolower($title));
                    })->pluck('name', $identifier)->all();
                }

                return [];
            },
            scroll: 10
        );

        // Get title details
        $response = spin(
            message: 'Fetching response...',
            callback: function () use ($selected_id) {
                try {
                    if ($this->title_type == IptvTypeEnum::SERIES) {
                        return (new IptvService)->getSeriesDetails($selected_id);
                    } else {
                        return (new IptvService)->getMovieDetails($selected_id);
                    }
                } catch (Exception $e) {
                    return $this->error('IPTV Service Error: '.$e->getMessage());
                }
            }
        );

        // Provide the folder title
        $folder_title = Str::trim(text(
            label: 'Use this '.$this->title_type.' title for folder naming:',
            default: data_get($response->json(), 'info.name'), // Default Name
            placeholder: data_get($response->json(), 'info.name'), // Default Name
            required: $this->title_type.' folder title is required.',
            validate: ['title' => 'required|max:255|min:3'],
        ));

        // Selected the downloader
        $this->downloader_type = select(
            label: 'Choose from the downloader available?',
            options: DownloaderTypeEnum::ALL,
            default: DownloaderTypeEnum::GOPEED,
        );

        // Optional: send to an extra top-level folder (DOWNLOAD_FOLDERS) instead of movies/ or series/
        $root = null;
        $folders = ExportService::folders();
        if ($folders) {
            $default_root = (new ExportService($this->title_type))->defaultRoot();
            // "+" keeps keys as-is (a spread would renumber numeric folder names)
            $root = (string) select(
                label: 'Download to which folder?',
                options: ['' => "{$default_root} (default)"] + array_combine($folders, $folders),
                default: '',
            );
            $root = $root === '' ? null : $root;
        }

        $this->exporter = new ExportService($this->title_type, $root);

        if ($this->title_type === IptvTypeEnum::SERIES) {
            $all_episodes = true;
            $selected_episode_ids = [];
            $selected_seasons = array_keys($response->json('episodes'));
            if (confirm(label: 'Do you want to download all Season(s)?', default: true) === false) {
                $selected_seasons = multiselect(
                    label: 'Which season(s) to download [Multiselect]?',
                    options: Arr::mapWithKeys($response->json('episodes'), function (array $item, int $key) {
                        return [$key => 'Season '.$key.' ['.count($item).' Episodes]'];
                    }),
                    required: true
                );
                if (confirm(label: 'Do you want to download all Episode(s)?', default: true) === false) {
                    $all_episodes = false;
                    $episode_list = [];
                    foreach ($response->json('episodes') as $season => $episodes) {
                        if (in_array($season, $selected_seasons)) {
                            foreach ($episodes as $episode) {
                                $episode_list[$episode['id']] = sprintf(
                                    'S%sE%s [%s]',
                                    sprintf('%02d', $episode['season']),
                                    sprintf('%02d', $episode['episode_num']),
                                    ($episode['title']),
                                );
                            }
                        }
                    }
                    $selected_episode_ids = multiselect(
                        label: 'Which episode(s) to download [Multiselect]?',
                        options: array_reverse($episode_list, true), // Sort the episode in reverse order
                        required: true
                    );
                }
            }
            $jobs = $this->exporter->episodeJobs(
                $response->json(),
                $folder_title,
                $selected_seasons,
                $all_episodes ? null : $selected_episode_ids,
            );
            foreach ($jobs as $job) {
                $this->downloadFile($job);
            }
        } else {
            $this->downloadFile($this->exporter->movieJob($response->json(), $folder_title));
        }

        pause('Press ENTER to continue.');
        clear();
    }

    private function downloadFile(array $job)
    {
        $result = $this->exporter->send($this->downloader_type, $job);
        $this->outputStatus($result['url'], $result['path'], $result['package'], $result['ok']);
    }

    private function outputStatus($url, $path, $package, $ok)
    {
        // line, info, comment, question, warn, and error
        $this->line("URL: {$url}");
        $this->line("Path: {$path}");
        $this->warn("Package: {$package}");
        if ($ok === false) {
            $this->error('An Error Happened!');
        } else {
            $this->info('Successfully Added');
        }
    }
}
