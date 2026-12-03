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
