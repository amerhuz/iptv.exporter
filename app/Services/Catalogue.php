<?php

namespace App\Services;

use App\Support\TitleName;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only queries against the SQLite catalogue index built by CatalogueIndexer.
 */
class Catalogue
{
    public function ready(): bool
    {
        $path = config('database.connections.catalogue.database');

        return is_file($path) && filesize($path) > 0;
    }

    public function meta(string $key): ?string
    {
        return $this->db()->table('meta')->where('key', $key)->value('value');
    }

    /** @return array<string, int> titles per type */
    public function totals(): array
    {
        return $this->db()->table('titles')->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type')->all();
    }

    public function latest(string $type, int $limit = 10): Collection
    {
        return $this->titles($type)->orderByDesc('added_at')->limit($limit)->get();
    }

    public function find(string $type, int $id): ?object
    {
        return $this->titles($type)->where('iptv_id', $id)->first();
    }

    /**
     * Titles whose normalized name contains every word of the query, newest first.
     */
    public function search(string $type, string $query, int $page = 1, int $per_page = 30): array
    {
        $builder = $this->searchQuery($type, $query);
        $total = (clone $builder)->count();
        $items = $builder->orderByDesc('added_at')->forPage($page, $per_page)->get();

        return ['items' => $items, 'total' => $total, 'has_more' => $page * $per_page < $total];
    }

    public function searchCount(string $type, string $query): int
    {
        return $this->searchQuery($type, $query)->count();
    }

    public function categories(string $type, string $filter = ''): Collection
    {
        $categories = $this->db()->table('categories')->where('type', $type)->orderBy('position')->get();
        $filter = TitleName::normalize($filter);

        return $filter === ''
            ? $categories
            : $categories->filter(fn ($c) => str_contains(TitleName::normalize($c->name), $filter))->values();
    }

    public function category(string $type, string $id): ?object
    {
        return $this->db()->table('categories')->where('type', $type)->where('id', $id)->first();
    }

    /**
     * Newest titles of a category.
     */
    public function categoryItems(string $type, string $category_id, int $page = 1, int $per_page = 30): Collection
    {
        return $this->db()->table('category_title as ct')
            ->join('titles as t', fn ($j) => $j->on('t.type', '=', 'ct.type')->on('t.iptv_id', '=', 'ct.iptv_id'))
            ->where('ct.type', $type)
            ->where('ct.category_id', $category_id)
            ->orderByDesc('ct.added_at')
            ->forPage($page, $per_page)
            ->select('t.*')
            ->get();
    }

    /** Genres of one type with at least $min titles, biggest first. */
    public function genres(string $type, int $min = 5): Collection
    {
        if (! $this->hasTable('genres')) {
            return collect();
        }

        return $this->db()->table('genres')->where('type', $type)->where('count', '>=', $min)->orderByDesc('count')->get();
    }

    public function genre(string $type, string $slug): ?object
    {
        return $this->hasTable('genres') ? $this->db()->table('genres')->where('type', $type)->where('slug', $slug)->first() : null;
    }

    public function genreItems(string $type, string $slug, int $page = 1, int $per_page = 30): Collection
    {
        return $this->db()->table('genre_title as gt')
            ->join('titles as t', fn ($j) => $j->on('t.type', '=', 'gt.type')->on('t.iptv_id', '=', 'gt.iptv_id'))
            ->where('gt.type', $type)
            ->where('gt.slug', $slug)
            ->orderByDesc('gt.added_at')
            ->forPage($page, $per_page)
            ->select('t.*')
            ->get();
    }

    /** @return list<int> distinct TMDB ids of all movies */
    public function movieTmdbIds(): array
    {
        return $this->db()->table('titles')->where('type', 'movie')->where('tmdb', '!=', '0')
            ->distinct()->pluck('tmdb')->map(fn ($id) => (int) $id)->filter()->values()->all();
    }

    /**
     * Every catalogue copy of the given TMDB works, with category names.
     *
     * @param  array<string, list<int>>  $ids  type => TMDB ids
     * @return array<string, list<object>> "type:tmdb" => copies
     */
    public function copiesByTmdb(array $ids): array
    {
        $copies = collect();
        foreach ($ids as $type => $tmdb_ids) {
            foreach (array_chunk(array_values(array_unique(array_map('strval', $tmdb_ids))), 500) as $chunk) {
                $copies = $copies->concat($this->titles($type)->whereIn('tmdb', $chunk)->orderByDesc('added_at')->get());
            }
        }
        if ($copies->isEmpty()) {
            return [];
        }

        $categories = [];
        foreach ($copies->groupBy('type') as $type => $rows) {
            foreach ($rows->pluck('iptv_id')->chunk(500) as $chunk) {
                $this->db()->table('category_title as ct')
                    ->join('categories as c', fn ($j) => $j->on('c.type', '=', 'ct.type')->on('c.id', '=', 'ct.category_id'))
                    ->where('ct.type', $type)->whereIn('ct.iptv_id', $chunk->all())
                    ->select('ct.iptv_id', 'c.name')->get()
                    ->each(function ($row) use (&$categories, $type) {
                        $categories[$type.':'.$row->iptv_id][] = $row->name;
                    });
            }
        }

        return $copies
            ->each(fn ($copy) => $copy->categories = array_values(array_unique($categories[$copy->type.':'.$copy->iptv_id] ?? [])))
            ->groupBy(fn ($copy) => $copy->type.':'.$copy->tmdb)
            ->map(fn ($group) => $group->values()->all())
            ->all();
    }

    /** Series whose cast or director mentions every word of $name (movies have no cast in the catalogue). */
    public function seriesByPerson(string $name, int $limit = 90): Collection
    {
        $words = array_filter(explode(' ', TitleName::normalize($name)));
        if (! $words || ! $this->db()->getSchemaBuilder()->hasColumn('titles', 'people')) {
            return collect();
        }
        $builder = $this->titles('series');
        foreach ($words as $word) {
            $builder->where('people', 'like', '%'.addcslashes($word, '%_\\').'%');
        }

        return $builder->orderByDesc('added_at')->limit($limit)->get();
    }

    private function hasTable(string $table): bool
    {
        return $this->db()->getSchemaBuilder()->hasTable($table);
    }

    private function searchQuery(string $type, string $query): Builder
    {
        $builder = $this->titles($type);
        foreach (array_filter(explode(' ', TitleName::normalize($query))) as $word) {
            $builder->where('search', 'like', '%'.addcslashes($word, '%_\\').'%', 'and');
        }

        return $builder;
    }

    private function titles(string $type): Builder
    {
        return $this->db()->table('titles')->where('type', $type);
    }

    private function db()
    {
        return DB::connection('catalogue');
    }
}
