@extends('layouts.app', ['pageTitle' => $title['title']])

@php
    $isSeries = $title['type'] === 'series';
    $episodeCount = collect($title['seasons'])->sum(fn ($s) => count($s['episodes']));
    $seasonCount = count($title['seasons']);
    $initials = fn ($name) => collect(preg_split('/\s+/u', trim($name)))->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('');
    $hue = fn ($name) => abs(crc32($name)) % 360;
@endphp

@section('content')
<div class="-mx-4 -mt-5">
    {{-- Hero --}}
    <div class="relative">
        <div class="h-48 sm:h-80 bg-neutral-800 bg-cover bg-top"
             style="background-image:url('{{ e($title['backdrop'] ?: $title['poster']) }}')"></div>
        <div class="absolute inset-0 bg-gradient-to-t from-neutral-950 via-neutral-950/70 to-transparent"></div>
        <button type="button" onclick="history.length > 1 ? history.back() : (location.href = '{{ route('home') }}')"
                class="absolute top-3 left-3 w-9 h-9 grid place-items-center rounded-full bg-black/60" aria-label="Back">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M15 18l-6-6 6-6"/></svg>
        </button>
    </div>

    <div class="max-w-5xl mx-auto">
        <div class="px-4 -mt-24 sm:-mt-32 relative flex gap-4 items-end">
            @if ($title['poster'])
                <img src="{{ $title['poster'] }}" alt="" referrerpolicy="no-referrer"
                     class="w-28 sm:w-44 aspect-[2/3] object-cover rounded-xl shadow-2xl bg-neutral-800 shrink-0" onerror="this.style.visibility='hidden'">
            @endif
            <div class="min-w-0 pb-1">
                <div class="flex flex-wrap gap-1.5 mb-2 text-xs">
                    @if ($title['prefix']) <span class="px-2 py-0.5 rounded bg-neutral-800 text-neutral-300">{{ $title['prefix'] }}</span> @endif
                    @if ($title['year']) <span class="px-2 py-0.5 rounded bg-neutral-800 text-neutral-300">{{ $title['year'] }}</span> @endif
                    @if ($title['rating'] > 0) <span class="px-2 py-0.5 rounded bg-accent-soft text-accent">★ {{ number_format($title['rating'], 1) }}</span> @endif
                    @if ($title['duration']) <span class="px-2 py-0.5 rounded bg-neutral-800 text-neutral-300">{{ $title['duration'] }}</span> @endif
                    @if ($title['resolution']) <span class="px-2 py-0.5 rounded bg-neutral-800 text-neutral-300">{{ $title['resolution'] }}</span> @endif
                    <span class="px-2 py-0.5 rounded bg-neutral-800 text-neutral-300">{{ $isSeries ? 'Series' : 'Movie' }}</span>
                </div>
                <h1 class="text-xl sm:text-3xl font-bold leading-tight" dir="auto">{{ $title['title'] }}</h1>
                @foreach (array_unique(array_filter([$title['english_name'], $title['provider_name']])) as $alt)
                    @if ($alt !== $title['title'])
                        <p class="text-sm text-neutral-400 mt-0.5" dir="auto">{{ $alt }}</p>
                    @endif
                @endforeach
                @if ($title['genre']) <p class="text-sm text-neutral-500" dir="auto">{{ $title['genre'] }}</p> @endif
            </div>
        </div>

        <div class="px-4 mt-5">
            <p class="text-neutral-300 text-sm sm:text-base max-w-3xl whitespace-pre-line" dir="auto">{{ $title['plot'] ?: 'No plot from the provider for this title.' }}</p>

            <div class="mt-5 flex flex-col sm:flex-row gap-2">
                <button type="button"
                        @click="$dispatch('open-download', { type: @js($title['type']), id: {{ $title['id'] }}, scope: @js($isSeries ? 'series' : 'movie') })"
                        class="flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-accent text-neutral-950 font-semibold active:scale-[.98]"
                        @if ($isSeries && ! $episodeCount) disabled @endif>
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>
                    @if ($isSeries)
                        Download full series ({{ $seasonCount }} {{ Str::plural('season', $seasonCount) }} · {{ $episodeCount }} {{ Str::plural('episode', $episodeCount) }})
                    @else
                        Download
                    @endif
                </button>
                @if ($title['trailer'])
                    <a href="https://www.youtube.com/watch?v={{ urlencode($title['trailer']) }}" target="_blank" rel="noopener"
                       class="flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-neutral-800 hover:bg-neutral-700 font-medium">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg> Trailer
                    </a>
                @endif
            </div>
        </div>

        {{-- Cast --}}
        @if ($title['cast'] || $title['director'])
            <div class="mt-8">
                <div class="px-4 flex items-baseline gap-3 mb-3">
                    <h2 class="text-lg font-semibold">Cast</h2>
                    @if ($title['director'])
                        <span class="text-xs text-neutral-500" dir="auto">Director: {{ $title['director'] }}</span>
                    @endif
                </div>
                <div class="flex gap-4 overflow-x-auto no-scrollbar px-4 pb-2">
                    @foreach ($title['cast'] as $person)
                        <div class="shrink-0 w-20 text-center">
                            @if ($person['photo'])
                                <img src="{{ $person['photo'] }}" alt="" loading="lazy" class="w-16 h-16 mx-auto rounded-full object-cover bg-neutral-800">
                            @else
                                <div class="w-16 h-16 mx-auto rounded-full grid place-items-center text-lg font-semibold text-neutral-950"
                                     style="background:hsl({{ $hue($person['name']) }} 45% 70%)">{{ $initials($person['name']) }}</div>
                            @endif
                            <p class="mt-1.5 text-xs leading-tight line-clamp-2" dir="auto">{{ $person['name'] }}</p>
                            @if ($person['character'])
                                <p class="text-[11px] leading-tight text-neutral-500 line-clamp-2" dir="auto">{{ $person['character'] }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Seasons + episodes --}}
        @if ($isSeries)
            <div class="px-4 mt-8 space-y-3">
                <h2 class="text-lg font-semibold">Seasons</h2>
                @forelse ($title['seasons'] as $season)
                    <div class="rounded-xl border border-neutral-800 bg-neutral-900 overflow-hidden" x-data="{ open: @js($loop->first) }">
                        <div class="flex items-center gap-3 p-3">
                            <button type="button" @click="open = !open" class="flex-1 flex items-center gap-2 text-left">
                                <svg class="w-4 h-4 transition" :class="open && 'rotate-90'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg>
                                <span class="font-semibold">Season {{ $season['number'] }}</span>
                                <span class="text-sm text-neutral-500">{{ count($season['episodes']) }} {{ Str::plural('episode', count($season['episodes'])) }}</span>
                            </button>
                            <button type="button"
                                    @click="$dispatch('open-download', { type: 'series', id: {{ $title['id'] }}, scope: 'season', season: {{ $season['number'] }} })"
                                    class="flex items-center gap-1.5 text-sm px-3 py-1.5 rounded-lg bg-neutral-800 hover:bg-neutral-700 text-accent font-medium">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>
                                Season
                            </button>
                        </div>
                        <ul x-show="open" x-collapse @unless($loop->first) x-cloak @endunless
                            class="divide-y divide-neutral-800 border-t border-neutral-800 max-h-[28rem] overflow-y-auto">
                            @foreach ($season['episodes'] as $episode)
                                <li class="flex items-center gap-3 px-3 py-2.5">
                                    <span class="text-xs font-mono text-neutral-500 w-14 shrink-0">{{ sprintf('S%02dE%02d', $season['number'], $episode['number']) }}</span>
                                    <span class="flex-1 min-w-0 truncate text-sm" dir="auto">{{ $episode['title'] }}</span>
                                    @if ($episode['resolution'])
                                        <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-neutral-800 text-neutral-300">{{ $episode['resolution'] }}</span>
                                    @endif
                                    <span class="text-xs text-neutral-500 hidden sm:inline w-16 text-right">{{ $episode['duration'] }}</span>
                                    <button type="button" aria-label="Download {{ sprintf('S%02dE%02d', $season['number'], $episode['number']) }}"
                                            @click="$dispatch('open-download', { type: 'series', id: {{ $title['id'] }}, scope: 'episode', season: {{ $season['number'] }}, episode_id: @js($episode['id']) })"
                                            class="w-9 h-9 grid place-items-center rounded-lg hover:bg-neutral-800 text-neutral-300 hover:text-accent">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <p class="text-neutral-500">The provider lists no episodes for this series.</p>
                @endforelse
            </div>
        @endif
    </div>
</div>
@endsection
