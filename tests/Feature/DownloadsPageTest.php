<?php

namespace Tests\Feature;

use App\Services\ExportService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Gopeed;
use Tests\Fixtures\Iptv;
use Tests\TestCase;

class DownloadsPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'services.iptv.base_url' => 'http://iptv.test',
            'services.iptv.username' => 'user',
            'services.iptv.password' => 'pass',
            'services.gopeed.base_url' => 'http://gopeed.test',
            'services.gopeed.default_path' => '/downloads/',
            'services.gopeed.api_key' => null,
            'services.web.password' => null,
        ]);
        Http::preventStrayRequests();
    }

    public function test_only_tagged_tasks_are_listed_and_bucketed(): void
    {
        Http::fake(['gopeed.test/api/v1/tasks' => Http::response(Gopeed::tasksResponse())]);

        $response = $this->getJson('/downloads/data')->assertOk();

        $this->assertSame(['t1', 't2', 't3', 't4'], collect($response->json('tasks'))->pluck('id')->sort()->values()->all());
        $response->assertJsonPath('counts', ['active' => 2, 'done' => 1, 'failed' => 1, 'downloading' => 1]);

        $tasks = collect($response->json('tasks'))->keyBy('id');
        $this->assertSame(['folder' => 'series/the.ark.[tmdbid-47663]/the.ark.s01', 'root' => 'series', 'group' => 'the.ark.[tmdbid-47663]', 'season' => 1],
            collect($tasks['t2'])->only('folder', 'root', 'group', 'season')->all());
        $this->assertSame([2_000, 500, 250, 'active'], [$tasks['t2']['size'], $tasks['t2']['downloaded'], $tasks['t2']['speed'], $tasks['t2']['bucket']]);
        $this->assertSame(['kids', 'bluey.[tmdbid-82728]', 0], [$tasks['t3']['root'], $tasks['t3']['group'], $tasks['t3']['speed']]);
        $this->assertSame(['family/noel.[tmdbid-609242]', null, 'failed'], [$tasks['t4']['folder'], $tasks['t4']['group'], $tasks['t4']['bucket']]);
        $this->assertNotNull($tasks['t1']['done_at']);
    }

    public function test_gopeed_down_is_a_502_with_a_message(): void
    {
        Http::fake(['gopeed.test/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('refused')]);

        $this->getJson('/downloads/data')->assertStatus(502)->assertJsonPath('message', "Can't reach Gopeed at http://gopeed.test.");
    }

    public function test_api_token_is_sent_and_a_401_is_explained(): void
    {
        config(['services.gopeed.api_key' => 'secret']);
        Http::fake(['gopeed.test/*' => Http::response(['code' => 1001, 'msg' => 'unauthorized'], 401)]);

        $this->getJson('/downloads/data')->assertStatus(502)->assertJsonPath('message', 'Gopeed refused the request: check GOPEED_API_KEY.');
        Http::assertSent(fn (Request $request) => $request->hasHeader('X-Api-Token', 'secret'));
    }

    public function test_new_tasks_are_labelled(): void
    {
        Http::fake(['gopeed.test/api/v1/tasks' => Http::response(['code' => 0])]);
        $exporter = new ExportService('movie');

        $this->assertTrue($exporter->send('Gopeed', $exporter->movieJob(Iptv::movieDetails(), 'Gunshot (2018)'))['ok']);
        Http::assertSent(fn (Request $request) => $request['req']['labels'] === ['app' => 'iptv-exporter', 'type' => 'movie']
            && ! $request->hasHeader('X-Api-Token'));
    }

    public function test_page_and_header_button_render(): void
    {
        $this->get('/downloads')->assertOk()
            ->assertSee('downloadsPage', false)
            ->assertSee('/icons/gopeed.svg', false)
            ->assertSee('gopeedBadge', false);

        config(['services.gopeed.base_url' => '']);
        $this->get('/downloads')->assertOk()->assertDontSee('gopeedBadge', false);
    }
}
