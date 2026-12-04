<?php

namespace Tests\Unit;

use App\Services\JellyfinService;
use PHPUnit\Framework\TestCase;

class JellyfinServiceTest extends TestCase
{
    public function test_episode_keys_expand_multi_episode_files_and_skip_placeholders(): void
    {
        $keys = JellyfinService::episodeKeys([
            ['ParentIndexNumber' => 1, 'IndexNumber' => 1],
            ['ParentIndexNumber' => 1, 'IndexNumber' => 2, 'IndexNumberEnd' => 3],
            ['ParentIndexNumber' => 1, 'IndexNumber' => 4, 'LocationType' => 'Virtual'],
            ['ParentIndexNumber' => 2, 'IndexNumber' => 1, 'LocationType' => 'FileSystem'],
            ['IndexNumber' => 9], // no season
        ]);

        $this->assertSame(['1:1', '1:2', '1:3', '2:1'], array_keys($keys));
    }

    public function test_name_key_ignores_prefix_year_and_country(): void
    {
        $this->assertSame('the ark', JellyfinService::nameKey('FR: The Ark (2023) (US)'));
        $this->assertSame('the ark', JellyfinService::nameKey('The  Ark'));
        $this->assertSame('', JellyfinService::nameKey(null));
    }
}
