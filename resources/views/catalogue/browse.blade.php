@extends('layouts.app', ['pageTitle' => $type === 'movie' ? 'Movies' : 'Series'])

@section('content')
    @php $base = route($type === 'movie' ? 'movies' : 'series'); @endphp
    <div x-data="categoryFilter(@js($base), @js($filter))">
        <div class="flex flex-wrap items-end gap-3 mb-5">
            <div>
                <h1 class="text-2xl font-bold">{{ $type === 'movie' ? 'Movies' : 'Series' }}</h1>
                <p class="text-xs text-neutral-500">{{ $all->count() }} categories · {{ number_format($total) }} titles</p>
            </div>
            <label class="relative ml-auto w-full sm:w-72">
                <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-neutral-500 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 5h18M6 12h12M10 19h4"/></svg>
                <input x-model="filter" @input="changed()" dir="auto" placeholder="Filter categories… / تصفية الأقسام"
                       class="w-full bg-neutral-900 border border-neutral-800 focus:border-accent focus:outline-none rounded-lg pl-9 pr-3 py-2 text-sm placeholder:text-neutral-500">
            </label>
        </div>

        {{-- Genre chips: movies use TMDB genres, series the provider's (mapped to English) --}}
        @if ($genres->isNotEmpty())
            <h2 class="text-sm font-semibold text-neutral-300 mb-1">Genres</h2>
            <div class="flex gap-2 overflow-x-auto no-scrollbar -mx-4 px-4 pb-4 mb-1">
                @foreach ($genres as $genre)
                    <a href="{{ route($type === 'movie' ? 'movies.genre' : 'series.genre', $genre->slug) }}"
                       class="shrink-0 text-xs px-3 py-1.5 rounded-full bg-neutral-800 text-neutral-200 hover:bg-accent hover:text-neutral-950 whitespace-nowrap">
                        <bdi>{{ $genre->name }}</bdi> <span class="opacity-60 ml-0.5">{{ $genre->count >= 1000 ? rtrim(rtrim(number_format($genre->count / 1000, 1), '0'), '.').'k' : $genre->count }}</span>
                    </a>
                @endforeach
            </div>
            <h2 class="text-sm font-semibold text-neutral-300 mb-1">Categories</h2>
        @endif

        {{-- Category chips: quick jump --}}
        <div class="flex gap-2 overflow-x-auto no-scrollbar -mx-4 px-4 pb-4 mb-2">
            @foreach ($all as $category)
                <a href="{{ route($type === 'movie' ? 'movies.category' : 'series.category', $category->id) }}"
                   x-show="matches(@js($category->name))"
                   class="shrink-0 text-xs px-3 py-1.5 rounded-full border border-neutral-700 text-neutral-300 hover:border-accent hover:text-accent whitespace-nowrap">
                    <bdi>{{ $category->name }}</bdi> <span class="text-neutral-500 ml-0.5">{{ number_format($category->count) }}</span>
                </a>
            @endforeach
        </div>

        <div x-ref="rows" :class="loading && 'opacity-50 transition'">
            @include('partials.category-rows')
        </div>
    </div>
@endsection
