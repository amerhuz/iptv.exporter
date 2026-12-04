<?php

namespace Tests\Fixtures;

/**
 * Small, trimmed copies of real IPTV provider responses.
 */
class Iptv
{
    public static function movies(): array
    {
        return [
            ['stream_id' => 789704, 'name' => 'AR-EG: عيار ناري', 'stream_icon' => 'https://img.test/gunshot.jpg', 'rating' => '7.3', 'tmdb' => '545514', 'added' => '1796000000', 'category_id' => '155', 'category_ids' => [155], 'container_extension' => 'mkv'],
            ['stream_id' => 789926, 'name' => 'FR: Joyeux Noël, Plankton (2026)', 'stream_icon' => 'https://img.test/plankton.jpg', 'rating' => '10', 'tmdb' => '1723884', 'added' => '1796100000', 'category_id' => '828', 'category_ids' => [828], 'container_extension' => 'mkv'],
            ['stream_id' => 700001, 'name' => 'EN: Old Movie (1990)', 'stream_icon' => '', 'rating' => '', 'tmdb' => '', 'added' => '1500000000', 'category_id' => '828', 'category_ids' => [828, 155], 'container_extension' => 'mp4'],
        ];
    }

    public static function series(): array
    {
        return [
            ['series_id' => 14417, 'name' => 'FR: The Ark (2023) (US)', 'cover' => 'https://img.test/ark.jpg', 'rating' => '6', 'tmdb' => '47663', 'last_modified' => '1796200000', 'category_id' => '36', 'category_ids' => [36],
                'genre' => 'Drame / Sci-Fi & Fantasy', 'cast' => 'Christie Burke, Reece Ritchie', 'director' => 'Dean Devlin'],
            ['series_id' => 17913, 'name' => '4K-AR: حب اسود', 'cover' => 'https://img.test/love.jpg', 'rating' => '0', 'tmdb' => '338385', 'last_modified' => '1796300000', 'category_id' => '36', 'category_ids' => [36],
                'genre' => 'Drama', 'cast' => 'سامر إسماعيل  يامن حجلي', 'director' => ''],
        ];
    }

    public static function movieCategories(): array
    {
        return [
            ['category_id' => '155', 'category_name' => 'افلام عربية حديثة', 'parent_id' => 0],
            ['category_id' => '828', 'category_name' => 'Foreign movies', 'parent_id' => 0],
        ];
    }

    public static function seriesCategories(): array
    {
        return [['category_id' => '36', 'category_name' => 'مسلسلات', 'parent_id' => 0]];
    }

    public static function movieDetails(): array
    {
        return [
            'info' => [
                'tmdb_id' => '545514',
                'name' => 'Gunshot (2018)',
                'cast' => 'أحمد الفيشاوي، روبي، محمد ممدوح',
                'director' => 'كريم الشناوي',
                'plot' => 'بعد إحدى المصادمات…',
                'genre' => 'Crime, Drama',
                'releasedate' => '2018-10-03',
                'duration' => '01:36:02',
                'youtube_trailer' => '4UfnRjd0HV8',
                'rating' => '7.3',
                'backdrop_path' => ['https://img.test/backdrop.jpg'],
                'video' => ['height' => 1080],
            ],
            'movie_data' => ['stream_id' => 789704, 'name' => 'AR-EG: عيار ناري', 'container_extension' => 'mkv'],
        ];
    }

    public static function seriesDetails(): array
    {
        $episode = fn ($id, $season, $number, $ext = 'mkv') => [
            'id' => (string) $id, 'episode_num' => $number, 'season' => $season, 'container_extension' => $ext,
            'title' => "FR: The Ark (2023) (US) - S0{$season}E0{$number} - Episode {$number}",
            'info' => ['duration' => '00:42:04', 'video' => ['height' => 2160]],
        ];

        return [
            'info' => ['name' => 'FR: The Ark (2023) (US)', 'tmdb' => '47663', 'cast' => 'Christie Burke, Reece Ritchie', 'plot' => 'In the future…', 'genre' => 'Sci-Fi', 'release_date' => '2023-02-01'],
            'episodes' => [
                '1' => [$episode(615391, 1, 1), $episode(615392, 1, 2)],
                '2' => [$episode(615393, 2, 1, 'mp4')],
            ],
        ];
    }

    public static function arabicSeriesDetails(): array
    {
        return [
            'info' => ['name' => '4K-AR: حب اسود', 'tmdb' => '338385', 'cast' => 'سامر إسماعيل  يامن حجلي', 'plot' => '…'],
            'episodes' => [
                '1' => [[
                    'id' => '900001', 'episode_num' => 1, 'season' => 1, 'container_extension' => 'mkv',
                    'title' => '4K-AR: حب اسود - S01E01 - Episode 1', 'info' => [],
                ]],
            ],
        ];
    }
}
