<?php

namespace App\Http\Controllers;

use App\Enums\IptvTypeEnum;
use App\Services\Catalogue;
use App\Services\TmdbService;
use Illuminate\Http\Request;

/**
 * Actor / director pages. /person/{id}: the person's whole TMDB filmography, each work marked with the
 * catalogue copies that match its TMDB id. /people?name=: fallback for names without a TMDB profile.
 */
class PersonController extends Controller
{
    public function __construct(private Catalogue $catalogue) {}

    public function show(int $id, TmdbService $tmdb)
    {
        if (! $this->catalogue->ready()) {
            return redirect()->route('home');
        }
        $person = $tmdb->person($id) ?? abort(404);

        $works = $this->works($person['combined_credits'] ?? []);
        $copies = $this->catalogue->copiesByTmdb([
            IptvTypeEnum::MOVIE => collect($works)->where('type', IptvTypeEnum::MOVIE)->pluck('tmdb')->all(),
            IptvTypeEnum::SERIES => collect($works)->where('type', IptvTypeEnum::SERIES)->pluck('tmdb')->all(),
        ]);
        foreach ($works as &$work) {
            $work['copies'] = array_map(fn ($copy) => $this->copy($copy), $copies[$work['type'].':'.$work['tmdb']] ?? []);
        }
        unset($work);

        $acted = array_values(array_filter($works, fn ($w) => array_diff($w['roles'], ['Director'])));
        $sections = [
            ['label' => 'Movies', 'works' => array_values(array_filter($acted, fn ($w) => $w['type'] === IptvTypeEnum::MOVIE))],
            ['label' => 'Series', 'works' => array_values(array_filter($acted, fn ($w) => $w['type'] === IptvTypeEnum::SERIES))],
            ['label' => 'Directed', 'works' => array_values(array_filter($works, fn ($w) => in_array('Director', $w['roles'], true)))],
        ];
        if (($person['known_for_department'] ?? '') === 'Directing') {
            $sections = [$sections[2], $sections[0], $sections[1]];
        }

        return view('person.show', [
            'person' => [
                'name' => $person['name'] ?? '',
                'department' => $person['known_for_department'] ?? '',
                'photo' => TmdbService::image($person['profile_path'] ?? null, 'w300'),
                'birthday' => $person['birthday'] ?? null,
                'place' => $person['place_of_birth'] ?? null,
                'bio' => $person['biography'] ?? '',
            ],
            'sections' => array_values(array_filter($sections, fn ($s) => $s['works'])),
            'total' => count($works),
            'available' => count(array_filter($works, fn ($w) => $w['copies'])),
        ]);
    }

    public function byName(Request $request)
    {
        if (! $this->catalogue->ready()) {
            return redirect()->route('home');
        }
        $name = trim((string) $request->query('name', ''));

        return view('person.by-name', ['name' => $name, 'items' => $name === '' ? collect() : $this->catalogue->seriesByPerson($name)]);
    }

    /**
     * TMDB cast + directing credits as one list of works, newest first.
     *
     * @return list<array{tmdb: int, type: string, title: string, year: string, poster: ?string, roles: list<string>}>
     */
    private function works(array $credits): array
    {
        $works = [];
        $add = function (array $credit, string $role) use (&$works) {
            $type = ($credit['media_type'] ?? '') === 'tv' ? IptvTypeEnum::SERIES : IptvTypeEnum::MOVIE;
            $key = $type.':'.$credit['id'];
            $works[$key] ??= [
                'tmdb' => (int) $credit['id'],
                'type' => $type,
                'title' => (string) ($credit['title'] ?? $credit['name'] ?? ''),
                'year' => substr((string) ($credit['release_date'] ?? $credit['first_air_date'] ?? ''), 0, 4),
                'poster' => TmdbService::image($credit['poster_path'] ?? null),
                'roles' => [],
            ];
            if (! in_array($role, $works[$key]['roles'], true)) {
                $works[$key]['roles'][] = $role;
            }
        };
        foreach ($credits['cast'] ?? [] as $credit) {
            $add($credit, trim((string) ($credit['character'] ?? '')) ?: 'Actor');
        }
        foreach ($credits['crew'] ?? [] as $credit) {
            if (($credit['job'] ?? '') === 'Director') {
                $add($credit, 'Director');
            }
        }

        $works = array_values($works);
        usort($works, fn ($a, $b) => strcmp($b['year'] ?: '0', $a['year'] ?: '0'));

        return $works;
    }

    /** One catalogue copy for the options sheet, with badges such as AR-SUBS, 4K, HDR, MKV. */
    private function copy(object $copy): array
    {
        $text = $copy->name.' '.implode(' ', $copy->categories);
        $badges = array_filter([
            $copy->prefix ?: null,
            preg_match('/\b(4K|UHD)\b/i', $text) ? '4K' : null,
            preg_match('/\bHDR\b/i', $text) ? 'HDR' : null,
            $copy->extension ? strtoupper($copy->extension) : null,
        ]);

        return [
            'id' => (int) $copy->iptv_id,
            'title' => $copy->title,
            'name' => $copy->name,
            'badges' => array_values(array_unique($badges)),
            'categories' => $copy->categories,
            'url' => route($copy->type === IptvTypeEnum::MOVIE ? 'movie.show' : 'series.show', $copy->iptv_id),
        ];
    }
}
