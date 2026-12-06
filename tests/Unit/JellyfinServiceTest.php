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

    public function test_location_gives_folder_title_and_root(): void
    {
        $this->assertSame(['folder' => 'the.ark.(2023).[tmdbid-1]', 'title' => 'the.ark', 'root' => 'series', 'path' => '/media/series/the.ark.(2023).[tmdbid-1]'],
            JellyfinService::location('Series', '/media/series/the.ark.(2023).[tmdbid-1]/'));
        $this->assertSame(['folder' => 'Mais (2020)', 'title' => 'Mais', 'root' => 'kids', 'path' => '/media/kids/Mais (2020)'],
            JellyfinService::location('Series', '/media/kids/Mais (2020)'));
        // Movies: the folder holding the file
        $this->assertSame(['folder' => 'gunshot.(2018).[tmdbid-545514]', 'title' => 'gunshot', 'root' => 'movies'],
            array_slice(JellyfinService::location('Movie', '/data/movies/gunshot.(2018).[tmdbid-545514]/gunshot.(2018).mkv'), 0, 3));
        $this->assertSame('', JellyfinService::location('Series', '/Mais')['root']);
        $this->assertNull(JellyfinService::location('Series', ''));
    }

    public function test_season_dirs_come_from_episode_paths(): void
    {
        $show = '/media/kids/Mais (2020)';
        $dirs = JellyfinService::seasonDirs([
            ['ParentIndexNumber' => 1, 'Path' => "{$show}/Season 1/Mais S01E01.mkv"],
            ['ParentIndexNumber' => 1, 'Path' => "{$show}/Season 1/Mais S01E02.mkv"],
            ['ParentIndexNumber' => 1, 'Path' => "{$show}/extras/S01E03.mkv"], // outvoted
            ['ParentIndexNumber' => 2, 'Path' => "{$show}/mais.S02E01.mkv"], // directly in the show folder
            ['ParentIndexNumber' => 3, 'Path' => "{$show}/a/b/S03E01.mkv"], // too deep: ignored
            ['ParentIndexNumber' => 4, 'Path' => "{$show}/Season 4/S04E01.mkv", 'LocationType' => 'Virtual'],
            ['ParentIndexNumber' => 5, 'Path' => '/elsewhere/S05E01.mkv'],
        ], $show.'/');

        $this->assertSame([1 => 'Season 1', 2 => ''], $dirs);
        $this->assertSame([], JellyfinService::seasonDirs([['ParentIndexNumber' => 1, 'Path' => '/x/S01E01.mkv']], ''));
    }
}
