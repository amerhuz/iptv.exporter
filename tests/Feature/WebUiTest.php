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

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // Never touch the real catalogue, provider, downloaders or TMDB.
        $this->index = tempnam(sys_get_temp_dir(), 'catalogue');
        config([
            'database.connections.catalogue.database' => $this->index,
            'services.iptv.base_url' => 'http://iptv.test',
            'services.iptv.username' => 'user',
            'services.iptv.password' => 'pass',
            'services.gopeed.base_url' => 'http://gopeed.test',
            'services.gopeed.default_path' => '/downloads/',
            'services.web.password' => null,
            'services.web.default_downloader' => 'Gopeed',
            'services.tmdb.api_key' => null,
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
