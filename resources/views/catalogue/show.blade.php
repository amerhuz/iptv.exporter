@extends('layouts.app', ['pageTitle' => $title['title']])

@php
    $isSeries = $title['type'] === 'series';
    $episodeCount = collect($title['seasons'])->sum(fn ($s) => count($s['episodes']));
    $seasonCount = count($title['seasons']);
    $initials = fn ($name) => collect(preg_split('/\s+/u', trim($name)))->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('');
    $hue = fn ($name) => abs(crc32($name)) % 360;
    // TMDB people get the full filmography page; provider-only names search the series cast text.
    $personUrl = fn ($id, $name) => $id ? route('person.show', $id) : route('person.name', ['name' => $name]);
    // Season/episode numbers for the selection component (ids are strings, as in the provider data)
    $pickerSeasons = collect($title['seasons'])->map(fn ($s) => ['n' => $s['number'], 'eps' => collect($s['episodes'])->map(fn ($e) => ['id' => $e['id'], 'n' => $e['number']])->all()])->all();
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
                @if ($title['genres'])
                    <div class="flex flex-wrap gap-1.5 mt-1.5">
                        @foreach ($title['genres'] as $genre)
                            @php $slug = \App\Support\Genres::slug($genre); @endphp
                            @if (isset($genreSlugs[$slug]))
                                <a href="{{ route($isSeries ? 'series.genre' : 'movies.genre', $slug) }}" class="text-xs px-2 py-0.5 rounded-full border border-neutral-700 text-neutral-300 hover:border-accent hover:text-accent" dir="auto">{{ $genre }}</a>
                            @else
                                <span class="text-xs px-2 py-0.5 rounded-full border border-neutral-800 text-neutral-500" dir="auto">{{ $genre }}</span>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="px-4 mt-5" @if (! $isSeries && $jellyfin) x-data="jellyfinMovie(@js(route('jellyfin.check')), {{ $title['id'] }})" @else x-data="{ jf: {}, download() { this.$dispatch('open-download', { type: 'movie', id: {{ $title['id'] }}, scope: 'movie' }) } }" @endif>
            <p class="text-neutral-300 text-sm sm:text-base max-w-3xl whitespace-pre-line" dir="auto">{{ $title['plot'] ?: 'No plot from the provider for this title.' }}</p>

            <div class="mt-5 flex flex-col sm:flex-row gap-2">
                @unless ($isSeries)
                    <button type="button"
                            @click="download()" :disabled="jf.state === 'checking'"
                            class="flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-accent text-neutral-950 font-semibold active:scale-[.98] disabled:bg-neutral-800 disabled:text-neutral-500">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>
                        <span x-text="jf.state === 'checking' ? 'Checking Jellyfin…' : (jf.found ? 'Download again' : 'Download')">Download</span>
                    </button>
                    @if ($jellyfin)
                        <button type="button" @click="check()" :disabled="jf.state === 'checking'"
                                class="flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-neutral-800 hover:bg-neutral-700 font-medium">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 5h16v11H4z"/><path d="M8 20h8M12 16v4"/><path d="M9 10.5l2 2 4-4"/></svg>
                            <span x-text="jf.state === 'checking' ? 'Checking…' : (jf.state === 'done' ? 'Check again' : 'Check Jellyfin')">Check Jellyfin</span>
                        </button>
                    @endif
                @endunless
                @if ($title['trailer'])
                    <a href="https://www.youtube.com/watch?v={{ urlencode($title['trailer']) }}" target="_blank" rel="noopener"
                       class="flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-neutral-800 hover:bg-neutral-700 font-medium">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg> Trailer
                    </a>
                @endif
            </div>
            @if (! $isSeries && $jellyfin)
                <p x-show="jf.state === 'done'" x-cloak class="mt-3 inline-flex items-center gap-2 text-sm rounded-lg px-3 py-2"
                   :class="jf.found ? 'bg-emerald-500/10 text-emerald-300' : 'bg-amber-500/10 text-amber-300'" x-text="jf.message"></p>
            @endif
        </div>

        {{-- Cast --}}
        @if ($title['cast'] || $title['director'])
            <div class="mt-8">
                <div class="px-4 flex items-baseline gap-3 mb-3">
                    <h2 class="text-lg font-semibold">Cast</h2>
                    @if ($title['director'])
                        <span class="text-xs text-neutral-500" dir="auto">{{ $isSeries && $title['director_id'] ? 'Created by' : 'Director' }}:
                            <a class="text-neutral-300 underline decoration-neutral-600 hover:text-accent" href="{{ $personUrl($title['director_id'], $title['director']) }}">{{ $title['director'] }}</a></span>
                    @endif
                </div>
                <div class="flex gap-4 overflow-x-auto no-scrollbar px-4 pb-2">
                    @foreach ($title['cast'] as $person)
                        <a href="{{ $personUrl($person['id'] ?? null, $person['name']) }}" class="shrink-0 w-20 text-center group">
                            @if ($person['photo'])
                                <img src="{{ $person['photo'] }}" alt="" loading="lazy" class="w-16 h-16 mx-auto rounded-full object-cover bg-neutral-800">
                            @else
                                <div class="w-16 h-16 mx-auto rounded-full grid place-items-center text-lg font-semibold text-neutral-950"
                                     style="background:hsl({{ $hue($person['name']) }} 45% 70%)">{{ $initials($person['name']) }}</div>
                            @endif
                            <p class="mt-1.5 text-xs leading-tight line-clamp-2 group-hover:text-accent" dir="auto">{{ $person['name'] }}</p>
                            @if ($person['character'])
                                <p class="text-[11px] leading-tight text-neutral-500 line-clamp-2" dir="auto">{{ $person['character'] }}</p>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Seasons + episodes: tick what you want, then one Download button in the bottom bar --}}
        @if ($isSeries)
            <div class="px-4 mt-8 space-y-3"
                 x-data="seriesPicker(@js($pickerSeasons), {{ $title['id'] }}, @js($jellyfin ? route('jellyfin.check') : null))">
                <div class="flex items-center gap-3">
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" class="w-5 h-5 accent-[#f5b301]" aria-label="Select all episodes"
                               :checked="state() === 'all'" x-effect="$el.indeterminate = state() === 'some'"
                               @change="setMany(allIds(), $event.target.checked)" @disabled(! $episodeCount)>
                        <h2 class="text-lg font-semibold">Seasons</h2>
                    </label>
                    <span class="text-xs text-neutral-500">{{ $seasonCount }} · {{ $episodeCount }} {{ Str::plural('episode', $episodeCount) }}</span>
                    @if ($jellyfin && $episodeCount)
                        <button type="button" @click="checkJellyfin()" :disabled="jf.state === 'checking'"
                                class="ml-auto flex items-center gap-1.5 text-sm px-3 py-1.5 rounded-lg bg-neutral-800 hover:bg-neutral-700 text-neutral-200 font-medium">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 5h16v11H4z"/><path d="M8 20h8M12 16v4"/><path d="M9 10.5l2 2 4-4"/></svg>
                            <span x-text="jf.state === 'checking' ? 'Checking…' : (jf.state === 'done' ? 'Check again' : 'Check Jellyfin')">Check Jellyfin</span>
                        </button>
                    @endif
                </div>
                <p x-show="jf.state === 'done'" x-cloak class="text-sm rounded-lg px-3 py-2"
                   :class="jf.found && !jf.error ? 'bg-emerald-500/10 text-emerald-300' : 'bg-amber-500/10 text-amber-300'" x-text="jf.message"></p>
                <p x-show="anchor" x-cloak class="text-sm rounded-lg px-3 py-2 bg-accent-soft text-accent">
                    Tap another episode to select the range. <button type="button" class="underline" @click="anchor = null">Cancel</button>
                </p>

                @forelse ($title['seasons'] as $season)
                    @php $n = $season['number']; @endphp
                    <div class="rounded-xl border border-neutral-800 bg-neutral-900 overflow-hidden"
                         x-data="{ open: @js($loop->first) }" x-init="$watch('jfRun', () => open = state({{ $n }}) !== 'none')">
                        <div class="flex items-center gap-3 p-3">
                            <input type="checkbox" class="w-5 h-5 accent-[#f5b301] shrink-0" aria-label="Select season {{ $n }}"
                                   :checked="state({{ $n }}) === 'all'" x-effect="$el.indeterminate = state({{ $n }}) === 'some'"
                                   @change="setMany(seasonIds({{ $n }}), $event.target.checked)">
                            <button type="button" @click="open = !open" class="flex-1 flex items-center gap-2 text-left min-w-0">
                                <span class="font-semibold shrink-0">Season {{ $n }}</span>
                                <span class="text-sm text-neutral-500 truncate" x-text="seasonNote({{ $n }})">{{ count($season['episodes']) }} {{ Str::plural('episode', count($season['episodes'])) }}</span>
                                <span x-show="seasonInLibrary({{ $n }})" x-cloak class="shrink-0 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-400">✓ In library</span>
                                <svg class="w-4 h-4 ml-auto shrink-0 transition text-neutral-500" :class="open && 'rotate-90'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg>
                            </button>
                        </div>
                        <ul x-show="open" x-collapse @unless($loop->first) x-cloak @endunless
                            class="divide-y divide-neutral-800 border-t border-neutral-800 max-h-[28rem] overflow-y-auto">
                            @foreach ($season['episodes'] as $episode)
                                @php $id = $episode['id']; $code = sprintf('S%02dE%02d', $n, $episode['number']); @endphp
                                <li role="checkbox" tabindex="0" aria-label="{{ $code }}" :aria-checked="!!sel[@js($id)]"
                                    class="flex items-center gap-3 px-3 py-2.5 cursor-pointer select-none"
                                    :class="[sel[@js($id)] && 'bg-accent/5', anchor === @js($id) && 'ring-1 ring-inset ring-accent', lib[@js($id)] && !sel[@js($id)] && 'text-neutral-500']"
                                    @click="tap(@js($id), $event)" @keydown.space.prevent="tap(@js($id), $event)" @keydown.enter.prevent="tap(@js($id), $event)"
                                    @pointerdown="pressStart(@js($id))" @pointerup="pressEnd()" @pointerleave="pressEnd()" @pointercancel="pressEnd()" @contextmenu.prevent>
                                    <input type="checkbox" class="w-5 h-5 accent-[#f5b301] shrink-0 pointer-events-none" tabindex="-1" aria-hidden="true" :checked="!!sel[@js($id)]">
                                    <span class="text-xs font-mono text-neutral-500 w-14 shrink-0">{{ $code }}</span>
                                    <span class="flex-1 min-w-0 truncate text-sm" dir="auto">{{ $episode['title'] }}</span>
                                    <span x-show="lib[@js($id)]" x-cloak class="shrink-0 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-400">In library</span>
                                    @if ($episode['resolution'])
                                        <span x-show="!lib[@js($id)]" class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-neutral-800 text-neutral-300">{{ $episode['resolution'] }}</span>
                                    @endif
                                    <span class="text-xs text-neutral-500 hidden sm:inline w-16 text-right">{{ $episode['duration'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <p class="text-neutral-500">The provider lists no episodes for this series.</p>
                @endforelse
                <div class="h-20"></div>

                {{-- One Download button for the series; sits above the phone tab bar --}}
                @if ($episodeCount)
                    <div class="fixed inset-x-0 z-30 bottom-[calc(3.85rem+env(safe-area-inset-bottom))] sm:bottom-0 bg-neutral-950/95 backdrop-blur border-t border-neutral-800 sm:pb-[env(safe-area-inset-bottom)]">
                        <div class="max-w-5xl mx-auto px-4 py-3 flex items-center gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold" x-text="count ? `${count} ${count === 1 ? 'episode' : 'episodes'} selected` : 'Select episodes to download'">Select episodes to download</p>
                                <p class="text-xs text-neutral-500 truncate" x-text="jf.state === 'checking' ? 'Checking Jellyfin…' : (count ? summary : 'Tick seasons or episodes')"></p>
                            </div>
                            <button type="button" x-show="count" x-cloak @click="clear()" class="text-sm text-neutral-400 hover:text-neutral-200 px-2">Clear</button>
                            <button type="button" :disabled="!count || jf.state === 'checking'" @click="download()"
                                    class="flex items-center gap-2 px-5 py-3 rounded-xl bg-accent text-neutral-950 font-semibold active:scale-[.98] disabled:bg-neutral-800 disabled:text-neutral-500">
                                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>
                                Download
                            </button>
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </div>
</div>
@endsection
