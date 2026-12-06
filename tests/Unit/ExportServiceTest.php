<?php

namespace Tests\Unit;

use App\Services\ExportService;
use Tests\Fixtures\Iptv;
use Tests\TestCase;

class ExportServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.iptv.base_url' => 'http://iptv.test:80',
            'services.iptv.username' => 'user',
            'services.iptv.password' => 'pass',
        ]);
    }

    public function test_movie_job_uses_jellyfin_naming(): void
    {
        $job = (new ExportService('movie'))->movieJob(Iptv::movieDetails(), 'Gunshot (2018)');

        $this->assertSame([
            'url' => 'http://iptv.test:80/movie/user/pass/789704.mkv',
            'path' => 'movies',
            'package' => 'gunshot.(2018).[tmdbid-545514]',
            'file_name' => 'gunshot.(2018).mkv',
        ], $job);
        $this->assertSame('movies/gunshot.(2018).[tmdbid-545514]/gunshot.(2018).mkv', (new ExportService('movie'))->targetPath($job));
    }

    public function test_movie_without_tmdb_id_uses_zero(): void
    {
        $details = Iptv::movieDetails();
        unset($details['info']['tmdb_id']);

        $this->assertSame('gunshot.[tmdbid-0]', (new ExportService('movie'))->movieJob($details, 'Gunshot')['package']);
    }

    public function test_episode_jobs_for_all_seasons(): void
    {
        $jobs = (new ExportService('series'))->episodeJobs(Iptv::seriesDetails(), 'The Ark');

        $this->assertCount(3, $jobs);
        $this->assertSame('http://iptv.test:80/series/user/pass/615391.mkv', $jobs[0]['url']);
        $this->assertSame('series/the.ark.[tmdbid-47663]/the.ark.s01/', $jobs[0]['path']);
        $this->assertSame('the.ark.S01E01', $jobs[0]['package']);
        $this->assertSame('the.ark.S01E01.mkv', $jobs[0]['file_name']);
        $this->assertSame('series/the.ark.[tmdbid-47663]/the.ark.s02/the.ark.S02E01.mp4', (new ExportService('series'))->targetPath($jobs[2]));
    }

    public function test_episode_jobs_filtered_by_season_and_episode(): void
    {
        $exporter = new ExportService('series');

        $this->assertSame(['615393'], array_column($exporter->episodeJobs(Iptv::seriesDetails(), 'The Ark', [2]), 'episode_id'));
        $this->assertSame(['615392'], array_column($exporter->episodeJobs(Iptv::seriesDetails(), 'The Ark', null, ['615392']), 'episode_id'));
        $this->assertSame([], $exporter->episodeJobs(Iptv::seriesDetails(), 'The Ark', [3]));
    }

    public function test_custom_root_replaces_movies_and_series_folders(): void
    {
        $movie = new ExportService('movie', 'kids');
        $job = $movie->movieJob(Iptv::movieDetails(), 'Gunshot (2018)');
        $this->assertSame('kids', $job['path']);
        $this->assertSame('kids/gunshot.(2018).[tmdbid-545514]/gunshot.(2018).mkv', $movie->targetPath($job));

        $series = new ExportService('series', 'kids');
        $jobs = $series->episodeJobs(Iptv::seriesDetails(), 'The Ark');
        $this->assertSame('kids/the.ark.[tmdbid-47663]/the.ark.s01/', $jobs[0]['path']);
        $this->assertSame('kids/the.ark.[tmdbid-47663]/the.ark.s02/the.ark.S02E01.mp4', $series->targetPath($jobs[2]));
    }

    public function test_exact_jellyfin_folders_are_reused(): void
    {
        // Season 1 lives in "Season 1", season 2 directly in the show folder; others get our naming
        $series = new ExportService('series', 'kids', 'The Ark (2023)', [1 => 'Season 1', 2 => '']);
        $jobs = $series->episodeJobs(Iptv::seriesDetails(), 'the.ark');
        $this->assertSame('kids/The Ark (2023)/Season 1/', $jobs[0]['path']);
        $this->assertSame('kids/The Ark (2023)/Season 1/the.ark.S01E01.mkv', $series->targetPath($jobs[0]));
        $this->assertSame('kids/The Ark (2023)/the.ark.S02E01.mp4', $series->targetPath($jobs[2]));
        $this->assertSame('series/The Ark (2023)/the.ark.s02/', (new ExportService('series', null, 'The Ark (2023)'))->episodeJobs(Iptv::seriesDetails(), 'the.ark', [2])[0]['path']);

        $movie = new ExportService('movie', null, 'Gunshot (2018)');
        $this->assertSame('movies/Gunshot (2018)/gunshot.mkv', $movie->targetPath($movie->movieJob(Iptv::movieDetails(), 'gunshot')));
    }

    public function test_folders_are_parsed_from_config(): void
    {
        config(['services.downloads.folders' => ' kids, family,,kids, ../etc ,a/b, 2024 ']);
        $this->assertSame(['kids', 'family', '2024'], ExportService::folders());

        config(['services.downloads.folders' => '']);
        $this->assertSame([], ExportService::folders());
    }

    public function test_default_root_per_type(): void
    {
        $this->assertSame('movies', (new ExportService('movie'))->defaultRoot());
        $this->assertSame('series', (new ExportService('series'))->defaultRoot());
    }

    public function test_test_downloader_reports_success_without_sending(): void
    {
        $exporter = new ExportService('movie');
        $result = $exporter->send('Test', $exporter->movieJob(Iptv::movieDetails(), 'Gunshot (2018)'));

        $this->assertTrue($result['ok']);
        $this->assertSame('movies', $result['path']);
        $this->assertSame('gunshot.(2018).[tmdbid-545514]', $result['package']);
    }
}
