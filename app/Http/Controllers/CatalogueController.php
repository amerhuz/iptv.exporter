<?php

namespace App\Http\Controllers;

use App\Enums\IptvTypeEnum;
use App\Services\Catalogue;
use App\Services\JellyfinService;
use App\Services\TitleDetails;
use Illuminate\Http\Request;

class CatalogueController extends Controller
{
    /** Category rows per "page" on the Movies / Series pages, and titles per row. */
    private const ROWS_PER_PAGE = 10;

    private const ROW_SIZE = 10;

    private const GRID_PAGE = 30;

    public function __construct(private Catalogue $catalogue) {}

    public function home()
    {
        if (! $this->catalogue->ready()) {
            return view('catalogue.empty', ['has_json' => $this->hasJson()]);
        }

        return view('catalogue.home', [
            'movies' => $this->catalogue->latest(IptvTypeEnum::MOVIE),
            'series' => $this->catalogue->latest(IptvTypeEnum::SERIES),
            'totals' => $this->catalogue->totals(),
            'indexed_at' => (int) $this->catalogue->meta('indexed_at'),
        ]);
    }

    public function search(Request $request)
    {
        if (! $this->catalogue->ready()) {
            return redirect()->route('home');
        }

        $query = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));
        $counts = [
            IptvTypeEnum::MOVIE => $query === '' ? 0 : $this->catalogue->searchCount(IptvTypeEnum::MOVIE, $query),
            IptvTypeEnum::SERIES => $query === '' ? 0 : $this->catalogue->searchCount(IptvTypeEnum::SERIES, $query),
        ];
        $type = $request->query('type');
        if (! in_array($type, IptvTypeEnum::MOVIE_SERIES, true)) {
            $type = $counts[IptvTypeEnum::MOVIE] === 0 && $counts[IptvTypeEnum::SERIES] > 0 ? IptvTypeEnum::SERIES : IptvTypeEnum::MOVIE;
        }
        $results = $query === ''
            ? ['items' => collect(), 'total' => 0, 'has_more' => false]
            : $this->catalogue->search($type, $query, $page, self::GRID_PAGE);

        $next = $results['has_more'] ? route('search', ['q' => $query, 'type' => $type, 'page' => $page + 1]) : null;

        if ($request->boolean('partial')) {
            return view($page > 1 ? 'partials.grid-items' : 'catalogue.search-results', compact('query', 'type', 'counts', 'results', 'next') + ['items' => $results['items']]);
        }

        return view('catalogue.search', compact('query', 'type', 'counts', 'results', 'next') + ['items' => $results['items']]);
    }

    /**
     * Movies / Series page: one row per category, in the provider's order.
     */
    public function browse(Request $request)
    {
        $type = $request->route('type');
        if (! $this->catalogue->ready()) {
            return redirect()->route('home');
        }

        $filter = trim((string) $request->query('filter', ''));
        $page = max(1, (int) $request->query('page', 1));
        $all = $this->catalogue->categories($type, $filter);
        $categories = $all->forPage($page, self::ROWS_PER_PAGE)->values();
        $rows = $categories->map(fn ($c) => ['category' => $c, 'items' => $this->catalogue->categoryItems($type, $c->id, 1, self::ROW_SIZE)]);
        $next = $page * self::ROWS_PER_PAGE < $all->count()
            ? route($type === IptvTypeEnum::MOVIE ? 'movies' : 'series', ['filter' => $filter, 'page' => $page + 1, 'partial' => 1])
            : null;
        $remaining = max(0, $all->count() - $page * self::ROWS_PER_PAGE);

        if ($request->boolean('partial')) {
            return view('partials.category-rows', compact('type', 'rows', 'next', 'remaining'));
        }

        return view('catalogue.browse', [
            'type' => $type,
            'filter' => $filter,
            'all' => $this->catalogue->categories($type),
            'shown_count' => $all->count(),
            'total' => $this->catalogue->totals()[$type] ?? 0,
        ] + compact('rows', 'next', 'remaining'));
    }

    public function category(Request $request, string $id)
    {
        // "type" is a route default; route values are passed by position, so read it explicitly.
        $type = $request->route('type');
        if (! $this->catalogue->ready()) {
            return redirect()->route('home');
        }
        $category = $this->catalogue->category($type, $id) ?? abort(404);
        $page = max(1, (int) $request->query('page', 1));
        $items = $this->catalogue->categoryItems($type, $id, $page, self::GRID_PAGE);
        $route = $type === IptvTypeEnum::MOVIE ? 'movies.category' : 'series.category';
        $next = $page * self::GRID_PAGE < $category->count ? route($route, ['id' => $id, 'page' => $page + 1, 'partial' => 1]) : null;

        if ($request->boolean('partial')) {
            return view('partials.grid-items', compact('items', 'next'));
        }

        return view('catalogue.category', compact('type', 'category', 'items', 'next'));
    }

    public function show(Request $request, TitleDetails $details, string $id)
    {
        try {
            $title = $details->load($request->route('type'), (int) $id);
        } catch (\Throwable $e) {
            report($e);

            return view('catalogue.error', ['message' => 'Could not load this title from the IPTV provider: '.$e->getMessage()]);
        }

        return view('catalogue.show', ['title' => $title, 'jellyfin' => (new JellyfinService)->configured()]);
    }

    private function hasJson(): bool
    {
        return is_file(storage_path('app/private/json/movies.json')) || is_file(storage_path('app/private/json/series.json'));
    }
}
