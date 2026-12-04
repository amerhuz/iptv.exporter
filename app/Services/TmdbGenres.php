<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Movie genres from TMDB, stored in their own SQLite file (connection "tmdb", storage/app/private/tmdb.sqlite).
 * Unlike the catalogue index this file is never rebuilt: iptv:genres only adds movies it hasn't seen, so the
 * first long run happens once and later refreshes only fetch new movies.
 */
class TmdbGenres
{
    public function exists(): bool
    {
        return is_file(config('database.connections.tmdb.database'));
    }

    public function ensureSchema(): void
    {
        $path = config('database.connections.tmdb.database');
        if (! is_file($path)) {
            @mkdir(dirname($path), 0775, true);
            touch($path);
        }
        $schema = $this->db()->getSchemaBuilder();
        if (! $schema->hasTable('tmdb_titles')) {
            $schema->create('tmdb_titles', function ($t) {
                $t->string('kind');
                $t->unsignedBigInteger('tmdb_id');
                $t->text('genres')->nullable(); // JSON list of English names
                $t->string('status'); // ok | missing
                $t->unsignedBigInteger('fetched_at');
                $t->primary(['kind', 'tmdb_id']);
            });
        }
    }

    /**
     * @param  list<int>  $ids
     * @return list<int> the ids not stored yet
     */
    public function unknown(string $kind, array $ids): array
    {
        $known = $this->db()->table('tmdb_titles')->where('kind', $kind)->pluck('tmdb_id')->map(fn ($id) => (int) $id)->flip();

        return array_values(array_filter($ids, fn ($id) => ! isset($known[$id])));
    }

    /**
     * @param  array<int, list<string>|null>  $results  tmdb id -> genres (null = TMDB has no such id)
     */
    public function store(string $kind, array $results): void
    {
        $rows = [];
        foreach ($results as $id => $genres) {
            $rows[] = [
                'kind' => $kind,
                'tmdb_id' => $id,
                'genres' => $genres === null ? null : json_encode(array_values($genres)),
                'status' => $genres === null ? 'missing' : 'ok',
                'fetched_at' => time(),
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            $this->db()->table('tmdb_titles')->upsert($chunk, ['kind', 'tmdb_id'], ['genres', 'status', 'fetched_at']);
        }
    }

    /**
     * @return array<int, list<string>> tmdb id -> genre names
     */
    public function all(string $kind): array
    {
        if (! $this->exists()) {
            return [];
        }
        $this->ensureSchema();

        $genres = [];
        foreach ($this->db()->table('tmdb_titles')->where('kind', $kind)->where('status', 'ok')->cursor() as $row) {
            $genres[(int) $row->tmdb_id] = json_decode($row->genres, true) ?: [];
        }

        return $genres;
    }

    private function db(): Connection
    {
        return DB::connection('tmdb');
    }
}
