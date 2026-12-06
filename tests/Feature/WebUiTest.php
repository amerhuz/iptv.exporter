<?php

namespace Tests\Feature;

use App\Services\CatalogueIndexer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Iptv;
use Tests\TestCase;

class WebUiTest extends TestCase
{
    private string $index;

    private string $tmdbStore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // Never touch the real catalogue, provider, downloaders or TMDB.
        $this->index = tempnam(sys_get_temp_dir(), 'catalogue');
        $this->tmdbStore = sys_get_temp_dir().'/tmdb-'.uniqid().'.sqlite'; // created by iptv:genres when needed
        config([
            'database.connections.catalogue.database' => $this->index,
            'database.connections.tmdb.database' => $this->tmdbStore,
            'services.iptv.base_url' => 'http://iptv.test',
            'services.iptv.username' => 'user',
            'services.iptv.password' => 'pass',
            'services.gopeed.base_url' => 'http://gopeed.test',
            'services.gopeed.default_path' => '/downloads/',
            'services.web.password' => null,
            'services.web.default_downloader' => 'Gopeed',
            'services.tmdb.api_key' => null,
            'services.jellyfin.base_url' => null,
            'services.jellyfin.api_key' => null,
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'iptv.test/player_api.php?*action=get_vod_info*' => Http::response(Iptv::movieDetails()),
            'iptv.test/player_api.php?*series_id=17913*' => Http::response(Iptv::arabicSeriesDetails()),
            'iptv.test/player_api.php?*action=get_series_info*' => Http::response(Iptv::seriesDetails()),
            'gopeed.test/api/v1/tasks' => Http::response(['code' => 0]),
        ]);

        Storage::fake('local');
        Storage::put('json/movies.json', json_encode(Iptv::movies()));
        Storage::put('json/series.json', json_encode(Iptv::series()));
        Storage::put('json/movie_categories.json', json_encode(Iptv::movieCategories()));
        Storage::put('json/series_categories.json', json_encode(Iptv::seriesCategories()));
        (new CatalogueIndexer)->build();
    }

    protected function tearDown(): void
    {
        @unlink($this->index);
        @unlink($this->tmdbStore);
        parent::tearDown();
    }

    public function test_index_counts_titles_and_categories(): void
    {
        $this->assertSame(
            ['movie' => ['titles' => 3, 'categories' => 2], 'series' => ['titles' => 2, 'categories' => 1]],
            json_decode(DB::connection('catalogue')->table('meta')->where('key', 'stats')->value('value'), true),
        );
    }

    public function test_home_lists_latest_titles(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['Latest movies', 'Joyeux Noël, Plankton (2026)', 'عيار ناري', 'Latest series', 'حب اسود', 'The Ark (2023) (US)']);
    }

    public function test_search_ignores_diacritics_and_prefixes(): void
    {
        $this->get('/search?q='.urlencode('عِيار'))->assertOk()->assertSee('عيار ناري')->assertDontSee('Plankton');
        $this->get('/search?q=noel')->assertOk()->assertSee('Joyeux Noël, Plankton (2026)');
        // Only series match: the series tab is chosen automatically
        $this->get('/search?q=ark')->assertOk()->assertSee('The Ark (2023) (US)');
    }

    public function test_movies_page_lists_categories_with_titles(): void
    {
        $this->get('/movies')->assertOk()->assertSeeInOrder(['افلام عربية حديثة', 'Foreign movies']);
        $this->get('/movies?filter=foreign&partial=1')->assertOk()->assertSee('Foreign movies')->assertDontSee('افلام عربية حديثة');
        $this->get('/movies/category/828')->assertOk()->assertSeeInOrder(['Joyeux Noël', 'Old Movie']);
        $this->get('/movies/category/999')->assertNotFound();
    }

    public function test_detail_pages_show_cast_and_seasons(): void
    {
        $this->get('/movie/789704')->assertOk()->assertSee('Gunshot (2018)')->assertSee('روبي')->assertSee('1h 36m');
        $this->get('/series/14417')->assertOk()->assertSee('Season 1')->assertSee('Season 2')->assertSee('S02E01')->assertSee('Reece Ritchie')->assertSee('4K');
    }

    public function test_preview_defaults_to_an_english_name(): void
    {
        $this->postJson('/download/preview', ['type' => 'movie', 'id' => 789704, 'scope' => 'movie'])
            ->assertOk()
            ->assertJsonPath('folder', 'Gunshot (2018)')
            ->assertJsonPath('arabic', false)
            ->assertJsonPath('downloader', 'Gopeed')
            ->assertJsonPath('files', ['movies/gunshot.(2018).[tmdbid-545514]/gunshot.(2018).mkv'])
            ->assertJsonPath('suggestions.1.arabic', true);
    }

    public function test_preview_for_arabic_only_titles_flags_the_name(): void
    {
        $this->postJson('/download/preview', ['type' => 'series', 'id' => 17913, 'scope' => 'series'])
            ->assertOk()
            ->assertJsonPath('folder', 'حب اسود')
            ->assertJsonPath('arabic', true);
    }

    public function test_arabic_names_are_rejected(): void
    {
        $this->postJson('/download', ['type' => 'series', 'id' => 17913, 'scope' => 'series', 'folder_title' => 'حب اسود', 'downloader' => 'Test'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('folder_title');

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'gopeed.test'));
    }

    public function test_season_is_sent_to_gopeed_with_series_paths(): void
    {
        $this->postJson('/download', ['type' => 'series', 'id' => 14417, 'scope' => 'season', 'season' => 1, 'folder_title' => 'The Ark', 'downloader' => 'Gopeed'])
            ->assertOk()
            ->assertJsonPath('sent', 2)
            ->assertJsonPath('failed', 0)
            ->assertJsonPath('results.1.file', 'series/the.ark.[tmdbid-47663]/the.ark.s01/the.ark.S01E02.mkv');

        Http::assertSent(fn (Request $request) => $request->url() === 'http://gopeed.test/api/v1/tasks'
            && $request['req']['url'] === 'http://iptv.test/series/user/pass/615391.mkv'
            && $request['opts']['name'] === 'the.ark.S01E01.mkv'
            && $request['opts']['path'] === '/downloads/series/the.ark.[tmdbid-47663]/the.ark.s01/');
    }

    public function test_single_episode_dry_run(): void
    {
        $this->postJson('/download', ['type' => 'series', 'id' => 14417, 'scope' => 'episode', 'episode_id' => '615393', 'folder_title' => 'The Ark', 'downloader' => 'Test'])
            ->assertOk()
            ->assertJsonPath('results', [['file' => 'series/the.ark.[tmdbid-47663]/the.ark.s02/the.ark.S02E01.mp4', 'ok' => true]]);
    }

    public function test_download_folders_replace_the_default_root(): void
    {
        config(['services.downloads.folders' => 'kids,family']);
        $this->postJson('/download/preview', ['type' => 'movie', 'id' => 789704, 'scope' => 'movie'])
            ->assertOk()
            ->assertJsonPath('folders', ['kids', 'family'])
            ->assertJsonPath('default_root', 'movies');

        $this->postJson('/download', ['type' => 'series', 'id' => 14417, 'scope' => 'episode', 'episode_id' => '615393', 'folder_title' => 'The Ark', 'root' => 'kids', 'downloader' => 'Test'])
            ->assertOk()
            ->assertJsonPath('results', [['file' => 'kids/the.ark.[tmdbid-47663]/the.ark.s02/the.ark.S02E01.mp4', 'ok' => true]]);

        $this->postJson('/download', ['type' => 'series', 'id' => 14417, 'scope' => 'episode', 'episode_id' => '615393', 'folder_title' => 'The Ark', 'root' => '../etc', 'downloader' => 'Test'])
            ->assertStatus(422);
    }

    public function test_selected_episodes_are_sent_in_order(): void
    {
        $this->postJson('/download/preview', ['type' => 'series', 'id' => 14417, 'scope' => 'selection', 'episode_ids' => ['615393', '615391', '615392']])
            ->assertOk()
            ->assertJsonPath('summary', '3 selected episodes · S01 E01–E02 · S02 E01');

        $this->postJson('/download', ['type' => 'series', 'id' => 14417, 'scope' => 'selection', 'episode_ids' => ['615393', '615391'], 'folder_title' => 'The Ark', 'downloader' => 'Gopeed'])
            ->assertOk()
            ->assertJsonPath('sent', 2)
            ->assertJsonPath('results.0.file', 'series/the.ark.[tmdbid-47663]/the.ark.s01/the.ark.S01E01.mkv')
            ->assertJsonPath('results.1.file', 'series/the.ark.[tmdbid-47663]/the.ark.s02/the.ark.S02E01.mp4');
        Http::assertSentCount(3); // details + 2 Gopeed tasks

        $this->postJson('/download', ['type' => 'series', 'id' => 14417, 'scope' => 'selection', 'episode_ids' => [], 'folder_title' => 'The Ark', 'downloader' => 'Test'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('episode_ids');
    }

    public function test_series_page_has_episode_picker_and_jellyfin_button_only_when_configured(): void
    {
        $this->get('/series/14417')->assertOk()
            ->assertSee('seriesPicker(', false)
            ->assertSee('Select episodes to download')
            ->assertDontSee('Check Jellyfin')
            ->assertDontSee('Download full series');

        $this->configureJellyfin();
        $this->get('/series/14417')->assertOk()->assertSee('Check Jellyfin');
        $this->get('/movie/789704')->assertOk()->assertSee('Check Jellyfin');
    }

    public function test_jellyfin_check_returns_episodes_already_in_the_library(): void
    {
        $this->configureJellyfin();
        Http::fake([
            'jellyfin.test/Items*' => Http::response(['Items' => [
                ['Id' => 'other', 'Name' => 'The Ark', 'ProviderIds' => ['Tmdb' => '1']],
                ['Id' => 'ark', 'Name' => 'The Ark', 'ProviderIds' => ['Tmdb' => '47663']],
            ]]),
            'jellyfin.test/Shows/ark/Episodes*' => Http::response(['Items' => [
                ['ParentIndexNumber' => 1, 'IndexNumber' => 1, 'LocationType' => 'FileSystem'],
                ['ParentIndexNumber' => 1, 'IndexNumber' => 2, 'LocationType' => 'Virtual'],
            ]]),
        ]);

        $this->postJson('/jellyfin/check', ['type' => 'series', 'id' => 14417])
            ->assertOk()
            ->assertJson(['found' => true, 'matched_by' => 'tmdb', 'in_library' => ['615391'], 'error' => null]);

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'http://jellyfin.test/Items')
            && $request->header('Authorization') === ['MediaBrowser Token="jf-key"']);
    }

    public function test_jellyfin_matches_our_folder_name_when_metadata_has_no_tmdb_id(): void
    {
        $this->configureJellyfin();
        Http::fake([
            'jellyfin.test/Items*' => Http::response(['Items' => [
                ['Id' => 'ark', 'Name' => 'the.ark', 'ProviderIds' => [], 'Path' => '/media/series/the.ark.[tmdbid-47663]'],
            ]]),
            'jellyfin.test/Shows/ark/Episodes*' => Http::response(['Items' => [
                ['ParentIndexNumber' => 1, 'IndexNumber' => 1, 'IndexNumberEnd' => 2],
            ]]),
        ]);

        $this->postJson('/jellyfin/check', ['type' => 'series', 'id' => 14417])
            ->assertOk()
            ->assertJson(['found' => true, 'matched_by' => 'path', 'in_library' => ['615391', '615392']])
            ->assertJsonPath('folder', ['folder' => 'the.ark.[tmdbid-47663]', 'title' => 'the.ark', 'root' => 'series', 'path' => '/media/series/the.ark.[tmdbid-47663]', 'root_known' => true, 'season_dirs' => []]);
    }

    public function test_jellyfin_problems_are_reported_without_failing(): void
    {
        $this->configureJellyfin();
        Http::fake(['jellyfin.test/*' => Http::response('nope', 401)]);

        $this->postJson('/jellyfin/check', ['type' => 'movie', 'id' => 789704])
            ->assertOk()
            ->assertJson(['found' => false, 'in_library' => []])
            ->assertJsonPath('error', 'Jellyfin refused the API key (check JELLYFIN_API_KEY).');
    }

    public function test_jellyfin_check_finds_movies_by_name_and_is_off_when_not_configured(): void
    {
        $this->postJson('/jellyfin/check', ['type' => 'movie', 'id' => 789704])->assertNotFound();

        $this->configureJellyfin();
        Http::fake(['jellyfin.test/Items*' => Http::response(['Items' => [['Id' => 'm1', 'Name' => 'Gunshot', 'ProviderIds' => []]]])]);

        $this->postJson('/jellyfin/check', ['type' => 'movie', 'id' => 789704])
            ->assertOk()
            ->assertJson(['found' => true, 'name' => 'Gunshot', 'matched_by' => 'name']);
    }

    public function test_jellyfin_check_returns_root_and_season_folders(): void
    {
        $this->configureJellyfin();
        config(['services.downloads.folders' => 'kids']);
        Http::fake([
            'jellyfin.test/Items*' => Http::response(['Items' => [
                ['Id' => 'ark', 'Name' => 'The Ark', 'ProviderIds' => ['Tmdb' => '47663'], 'Path' => '/media/kids/The Ark (2023)'],
            ]]),
            'jellyfin.test/Shows/ark/Episodes*' => Http::response(['Items' => [
                ['ParentIndexNumber' => 1, 'IndexNumber' => 1, 'Path' => '/media/kids/The Ark (2023)/Season 1/The Ark S01E01.mkv'],
            ]]),
        ]);

        $this->postJson('/jellyfin/check', ['type' => 'series', 'id' => 14417])
            ->assertOk()
            ->assertJsonPath('folder.folder', 'The Ark (2023)')
            ->assertJsonPath('folder.title', 'The Ark')
            ->assertJsonPath('folder.root', 'kids')
            ->assertJsonPath('folder.root_known', true)
            ->assertJsonPath('folder.season_dirs', ['1' => 'Season 1']);
    }

    public function test_jellyfin_folder_locks_the_download_target(): void
    {
        config(['services.downloads.folders' => 'kids']);
        $jellyfin = ['folder' => 'The Ark (2023)', 'title' => 'The Ark', 'root' => 'kids', 'root_known' => true, 'season_dirs' => ['1' => 'Season 1'], 'path' => '/media/kids/The Ark (2023)'];
        $target = ['type' => 'series', 'id' => 14417, 'scope' => 'selection', 'episode_ids' => ['615392', '615393']];

        // folder_title and root from the client are ignored: Jellyfin's folder wins
        $this->postJson('/download/preview', $target + ['jellyfin' => $jellyfin, 'folder_title' => 'Something Else', 'root' => 'kids'])
            ->assertOk()
            ->assertJsonPath('locked', ['folder' => 'The Ark (2023)', 'root' => 'kids', 'season_dirs' => ['1' => 'Season 1']])
            ->assertJsonPath('jellyfin_hint', null)
            ->assertJsonPath('files', ['kids/The Ark (2023)/Season 1/the.ark.S01E02.mkv', 'kids/The Ark (2023)/the.ark.s02/the.ark.S02E01.mp4']);

        $this->postJson('/download', $target + ['jellyfin' => $jellyfin, 'downloader' => 'Test'])
            ->assertOk()
            ->assertJsonPath('results.0.file', 'kids/The Ark (2023)/Season 1/the.ark.S01E02.mkv');

        // Arabic folder names are fine when Jellyfin already uses them
        $this->postJson('/download', $target + ['jellyfin' => ['folder' => 'حب اسود', 'title' => 'حب اسود', 'root' => 'series'], 'downloader' => 'Test'])
            ->assertOk()
            ->assertJsonPath('results.0.file', 'series/حب اسود/حب.اسود.s01/حب.اسود.S01E02.mkv');
    }

    public function test_jellyfin_folder_outside_download_folders_falls_back_to_the_default_root(): void
    {
        $this->postJson('/download/preview', ['type' => 'movie', 'id' => 789704, 'scope' => 'movie', 'jellyfin' => ['folder' => 'Gunshot (2018)', 'title' => 'Gunshot', 'root' => 'films']])
            ->assertOk()
            ->assertJsonPath('locked.root', 'movies')
            ->assertJsonPath('files', ['movies/Gunshot (2018)/gunshot.mkv'])
            ->assertJsonPath('jellyfin_hint', 'Jellyfin keeps this title in "films/", which isn\'t one of the download folders, so files go to "movies/Gunshot (2018)/".');
    }

    public function test_jellyfin_folder_names_cannot_escape(): void
    {
        $target = ['type' => 'series', 'id' => 14417, 'scope' => 'series', 'downloader' => 'Test'];
        foreach ([['folder' => '../etc', 'title' => 'x'], ['folder' => 'ok', 'title' => 'a/b'], ['folder' => 'ok', 'title' => 'ok', 'season_dirs' => ['1' => '..']]] as $bad) {
            $this->postJson('/download', $target + ['jellyfin' => $bad])->assertStatus(422);
        }
    }

    public function test_posters_have_no_download_button(): void
    {
        $this->get('/')->assertOk()->assertDontSee('Download movie')->assertDontSee('Download full series');
    }

    public function test_series_genres_are_merged_across_languages_and_kept_per_type(): void
    {
        $this->get('/series')->assertOk()->assertSee('Genres')->assertSee('/series/genre/drama', false);
        $this->get('/series/genre/drama')->assertOk()->assertSeeInOrder(['Drama', 'series', 'حب اسود', 'The Ark (2023) (US)']);
        $this->get('/series/genre/sci-fi-and-fantasy')->assertOk()->assertSee('The Ark')->assertDontSee('حب اسود');
        $this->get('/movies/genre/drama')->assertNotFound(); // no movie genres before iptv:genres
    }

    public function test_movie_genres_come_from_tmdb_once(): void
    {
        config(['services.tmdb.api_key' => 'k']);
        Http::fake([
            'api.themoviedb.org/3/movie/545514*' => Http::response(['id' => 545514, 'genres' => [['id' => 80, 'name' => 'Crime'], ['id' => 18, 'name' => 'Drama']]]),
            'api.themoviedb.org/3/movie/1723884*' => Http::response(['status_code' => 34], 404),
        ]);

        $this->artisan('iptv:genres')->assertSuccessful();
        $this->artisan('iptv:genres')->expectsOutput('All movie genres are already fetched.')->assertSuccessful();
        Http::assertSentCount(2); // one request per movie, none on the second run

        $this->get('/movies/genre/drama')->assertOk()->assertSee('عيار ناري')->assertDontSee('Plankton')->assertDontSee('The Ark');
        $this->get('/movies')->assertOk()->assertSee('/movies/genre/crime', false);
    }

    public function test_movie_genres_stop_when_tmdb_keeps_failing_and_resume_later(): void
    {
        config(['services.tmdb.api_key' => 'k']);
        \Illuminate\Support\Sleep::fake();
        $down = true;
        Http::fake(['api.themoviedb.org/3/movie/*' => function () use (&$down) {
            return $down
                ? Http::response(['status_message' => 'Too many requests'], 429)
                : Http::response(['genres' => [['name' => 'Drama']]]);
        }]);

        $this->artisan('iptv:genres')->expectsOutputToContain('TMDB keeps failing (HTTP 429)')->assertFailed();

        $down = false;
        $this->artisan('iptv:genres')->expectsOutputToContain('Done: 2 movies')->assertSuccessful();
    }

    public function test_person_page_lists_the_whole_filmography_with_catalogue_copies(): void
    {
        config(['services.tmdb.api_key' => 'k']);
        Http::fake(['api.themoviedb.org/3/person/99*' => Http::response([
            'id' => 99, 'name' => 'Some Actor', 'known_for_department' => 'Acting', 'biography' => 'Bio.', 'profile_path' => '/p.jpg',
            'combined_credits' => [
                'cast' => [
                    ['id' => 545514, 'media_type' => 'movie', 'title' => 'Gunshot', 'release_date' => '2018-10-03', 'character' => 'Khaled', 'poster_path' => '/g.jpg'],
                    ['id' => 47663, 'media_type' => 'tv', 'name' => 'The Ark', 'first_air_date' => '2023-02-01', 'character' => 'Lane'],
                    ['id' => 1, 'media_type' => 'movie', 'title' => 'Unknown Film', 'release_date' => '2001-01-01', 'character' => ''],
                ],
                'crew' => [['id' => 47663, 'media_type' => 'tv', 'name' => 'The Ark', 'job' => 'Director'], ['id' => 2, 'media_type' => 'movie', 'title' => 'Edited', 'job' => 'Editor']],
            ],
        ])]);

        $this->get('/person/99')->assertOk()
            ->assertSeeInOrder(['Some Actor', 'All (3)', 'Available only (2)', 'Movies', 'Gunshot', 'Khaled', 'Unknown Film', 'Not in catalogue', 'Series', 'The Ark', 'Directed', 'The Ark'])
            ->assertDontSee('Edited')
            ->assertSee('789704') // the movie copy's id, used by the options sheet
            ->assertSee('AR-EG');
    }

    public function test_names_without_tmdb_profile_search_series_cast(): void
    {
        $this->get('/movie/789704')->assertOk()->assertSee('/people?name=', false);
        $this->get('/people?name='.urlencode('reece ritchie'))->assertOk()->assertSee('The Ark (2023) (US)')->assertDontSee('حب اسود');
        $this->get('/people?name='.urlencode('يامن'))->assertOk()->assertSee('حب اسود');
    }

    private function configureJellyfin(): void
    {
        config(['services.jellyfin.base_url' => 'http://jellyfin.test/', 'services.jellyfin.api_key' => 'jf-key']);
    }

    public function test_pages_link_the_app_manifest_and_tab_bar(): void
    {
        $this->get('/')->assertOk()->assertSee('rel="manifest" href="/manifest.webmanifest"', false)->assertSee('aria-label="Main"', false);

        config(['services.web.password' => 'secret']);
        $this->get('/login')->assertOk()->assertSee('rel="manifest" href="/manifest.webmanifest"', false);
    }

    public function test_manifest_is_installable(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/', $manifest['start_url']);
        $sizes = array_column($manifest['icons'], 'sizes');
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
        $this->assertContains('maskable', array_column($manifest['icons'], 'purpose'));
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
    }

    public function test_password_protects_the_ui_when_set(): void
    {
        config(['services.web.password' => 'secret']);

        $this->get('/')->assertRedirect('/login');
        $this->postJson('/download', [])->assertUnauthorized();
        $this->post('/login', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/login', ['password' => 'secret'])->assertRedirect('/');
        $this->get('/')->assertOk();
    }
}
