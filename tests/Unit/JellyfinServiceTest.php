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

    public function test_folder_title_is_exact_only_for_our_naming(): void
    {
        $this->assertSame(['title' => 'the.ark.(2023)', 'exact' => true, 'path' => '/tv/the.ark.(2023).[tmdbid-1]'],
            JellyfinService::folderTitle('Series', '/tv/the.ark.(2023).[tmdbid-1]/', 1));
        $this->assertSame(['title' => 'The Ark (2023)', 'exact' => false, 'path' => '/tv/The Ark (2023) [tmdbid-1]'],
            JellyfinService::folderTitle('Series', '/tv/The Ark (2023) [tmdbid-1]', 1));
        // Movies: the folder holding the file
        $this->assertSame('gunshot.(2018)', JellyfinService::folderTitle('Movie', '/movies/gunshot.(2018).[tmdbid-545514]/gunshot.(2018).mkv', 545514)['title']);
        $this->assertTrue(JellyfinService::folderTitle('Movie', '/movies/gunshot.(2018).[tmdbid-545514]/gunshot.(2018).mkv', 545514)['exact']);
        $this->assertNull(JellyfinService::folderTitle('Series', '', 1));
    }
}
