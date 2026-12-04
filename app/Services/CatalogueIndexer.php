<?php

namespace App\Services;

use App\Enums\IptvTypeEnum;
use App\Support\Genres;
use App\Support\TitleName;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Builds the SQLite search index (connection "catalogue") from the JSON files that iptv:assets writes:
 * json/movies.json, json/series.json and, when present, json/movie_categories.json / json/series_categories.json.
 *
 * Genres: series from series.json (mapped to English by Genres), movies from TMDB via iptv:genres (tmdb.sqlite).
 *
 * The index is written to a temporary file and moved into place at the end, so the web UI keeps
 * serving the old index while a rebuild runs.
 */
class CatalogueIndexer
{
    public const FILES = [
        IptvTypeEnum::MOVIE => ['titles' => 'json/movies.json', 'categories' => 'json/movie_categories.json'],
        IptvTypeEnum::SERIES => ['titles' => 'json/series.json', 'categories' => 'json/series_categories.json'],
    ];

    /**
     * @param  callable(string): void|null  $progress
     * @return array<string, array{titles: int, categories: int}>
     */
    public function build(?callable $progress = null): array
    {
        ini_set('memory_limit', '1024M');
        $progress ??= fn () => null;

        $target = config('database.connections.catalogue.database');
        $temp = $target.'.building';
        @unlink($temp);
        touch($temp);

        config(['database.connections.catalogue_build' => array_merge(
            config('database.connections.catalogue'),
            ['database' => $temp, 'journal_mode' => 'off', 'synchronous' => 'off'],
        )]);
        DB::purge('catalogue_build');
        $db = DB::connection('catalogue_build');

        try {
            $this->createSchema($db);
            $stats = [];
            foreach (self::FILES as $type => $files) {
                if (! Storage::exists($files['titles'])) {
                    $progress("Skipping {$type}: {$files['titles']} not found");
                    $stats[$type] = ['titles' => 0, 'categories' => 0];

                    continue;
                }
                $progress("Indexing {$type} titles");
                $stats[$type] = $this->indexType($db, $type, $files);
            }
            $db->table('meta')->insert([
                ['key' => 'indexed_at', 'value' => (string) time()],
                ['key' => 'stats', 'value' => json_encode($stats)],
            ]);
        } catch (\Throwable $e) {
            DB::purge('catalogue_build');
            @unlink($temp);
            throw $e;
        }

        DB::purge('catalogue_build');
        if (! rename($temp, $target)) {
            throw new RuntimeException("Could not move the new index to {$target}.");
        }
        DB::purge('catalogue');

        return $stats;
    }

    private function createSchema(Connection $db): void
    {
        $schema = $db->getSchemaBuilder();

        $schema->create('titles', function (Blueprint $t) {
            $t->string('type');
            $t->unsignedBigInteger('iptv_id');
            $t->string('name');
            $t->string('title');
            $t->string('prefix');
            $t->string('search');
            $t->string('poster')->nullable();
            $t->decimal('rating', 4, 2)->default(0);
            $t->string('tmdb')->default('0');
            $t->unsignedBigInteger('added_at')->default(0);
            $t->string('extension')->nullable();
            $t->text('people')->nullable(); // series: normalized cast + director, for /people?name=
            $t->primary(['type', 'iptv_id']);
            $t->index(['type', 'added_at']);
            $t->index(['type', 'tmdb']);
        });

        $schema->create('genres', function (Blueprint $t) {
            $t->string('type');
            $t->string('slug');
            $t->string('name');
            $t->unsignedInteger('count');
            $t->primary(['type', 'slug']);
        });

        $schema->create('genre_title', function (Blueprint $t) {
            $t->string('type');
            $t->string('slug');
            $t->unsignedBigInteger('iptv_id');
            $t->unsignedBigInteger('added_at');
            $t->index(['type', 'slug', 'added_at']);
        });

        $schema->create('categories', function (Blueprint $t) {
            $t->string('type');
            $t->string('id');
            $t->string('name');
            $t->unsignedInteger('position');
            $t->unsignedInteger('count')->default(0);
            $t->primary(['type', 'id']);
        });

        $schema->create('category_title', function (Blueprint $t) {
            $t->string('type');
            $t->string('category_id');
            $t->unsignedBigInteger('iptv_id');
            $t->unsignedBigInteger('added_at');
            $t->index(['type', 'category_id', 'added_at']);
        });

        $schema->create('meta', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value');
        });
    }

    /**
     * @return array{titles: int, categories: int}
     */
    private function indexType(Connection $db, string $type, array $files): array
    {
        $items = json_decode(Storage::get($files['titles']), true);
        if (! is_array($items)) {
            throw new RuntimeException("{$files['titles']} is not valid JSON.");
        }

        $is_movie = $type === IptvTypeEnum::MOVIE;
        $titles = [];
        $links = [];
        $counts = [];
        $genre_links = [];
        $genre_names = [];
        $genre_counts = [];
        $genre_seen = [];
        $movie_genres = $is_movie ? (new TmdbGenres)->all(IptvTypeEnum::MOVIE) : [];

        $db->beginTransaction();
        foreach ($items as $item) {
            $id = (int) ($is_movie ? ($item['stream_id'] ?? 0) : ($item['series_id'] ?? 0));
            if ($id === 0) {
                continue;
            }
            $name = (string) ($item['name'] ?? '');
            $added = (int) ($is_movie ? ($item['added'] ?? 0) : ($item['last_modified'] ?? 0));

            $tmdb = (string) (($item['tmdb'] ?? '0') ?: '0');
            $people = $is_movie ? null : trim(($item['cast'] ?? '').' | '.($item['director'] ?? ''), ' |');

            $titles[$id] = [
                'type' => $type,
                'iptv_id' => $id,
                'name' => $name,
                'title' => TitleName::strip($name),
                'prefix' => TitleName::prefix($name),
                'search' => TitleName::normalize($name),
                'poster' => ($is_movie ? ($item['stream_icon'] ?? null) : ($item['cover'] ?? null)) ?: null,
                'rating' => is_numeric($item['rating'] ?? null) ? (float) $item['rating'] : 0,
                'tmdb' => $tmdb,
                'added_at' => $added,
                'extension' => $is_movie ? ($item['container_extension'] ?? null) : null,
                'people' => $people ? TitleName::normalize($people) : null,
            ];

            // The provider sometimes lists a title twice; count its genres once.
            $genres = isset($genre_seen[$id]) ? [] : ($is_movie ? array_map([Genres::class, 'canonical'], $movie_genres[(int) $tmdb] ?? []) : Genres::split($item['genre'] ?? ''));
            $genre_seen[$id] = true;
            foreach (array_unique($genres) as $genre) {
                $slug = Genres::slug($genre);
                $genre_names[$slug] ??= $genre;
                $genre_counts[$slug] = ($genre_counts[$slug] ?? 0) + 1;
                $genre_links[] = ['type' => $type, 'slug' => $slug, 'iptv_id' => $id, 'added_at' => $added];
            }

            $category_ids = $item['category_ids'] ?? [];
            if (empty($category_ids) && isset($item['category_id'])) {
                $category_ids = [$item['category_id']];
            }
            foreach (array_unique(array_map('strval', $category_ids)) as $category_id) {
                $links[] = ['type' => $type, 'category_id' => $category_id, 'iptv_id' => $id, 'added_at' => $added];
                $counts[$category_id] = ($counts[$category_id] ?? 0) + 1;
            }

            if (count($titles) >= 500) {
                $db->table('titles')->insertOrIgnore(array_values($titles));
                $titles = [];
            }
            if (count($links) >= 500) {
                $db->table('category_title')->insert($links);
                $links = [];
            }
            if (count($genre_links) >= 500) {
                $db->table('genre_title')->insert($genre_links);
                $genre_links = [];
            }
        }
        unset($items);
        if ($titles) {
            $db->table('titles')->insertOrIgnore(array_values($titles));
        }
        if ($links) {
            $db->table('category_title')->insert($links);
        }
        if ($genre_links) {
            $db->table('genre_title')->insert($genre_links);
        }
        $genre_rows = [];
        foreach ($genre_counts as $slug => $count) {
            $genre_rows[] = ['type' => $type, 'slug' => $slug, 'name' => $genre_names[$slug], 'count' => $count];
        }
        foreach (array_chunk($genre_rows, 500) as $chunk) {
            $db->table('genres')->insert($chunk);
        }

        // Categories, in the provider's order; ids without a name file fall back to "Category N".
        $names = Storage::exists($files['categories'])
            ? json_decode(Storage::get($files['categories']), true) ?: []
            : [];
        $rows = [];
        $position = 0;
        foreach ($names as $category) {
            $id = (string) ($category['category_id'] ?? '');
            if ($id === '' || empty($counts[$id])) {
                continue;
            }
            $rows[$id] = ['type' => $type, 'id' => $id, 'name' => (string) $category['category_name'], 'position' => $position++, 'count' => $counts[$id]];
        }
        foreach ($counts as $id => $count) {
            $rows[$id] ??= ['type' => $type, 'id' => (string) $id, 'name' => "Category {$id}", 'position' => $position++, 'count' => $count];
        }
        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            $db->table('categories')->insert($chunk);
        }
        $db->commit();

        return [
            'titles' => $db->table('titles')->where('type', $type)->count(),
            'categories' => count($rows),
        ];
    }
}
