@extends('layouts.app', ['pageTitle' => $person['name']])

{{-- Actor / director: whole TMDB filmography; works in the catalogue open an options sheet (one row per copy). --}}
@section('content')
<div x-data="{ filter: 'all', bio: false, options: null }" @keydown.escape.window="options = null">
    <div class="flex gap-4 items-start">
        @if ($person['photo'])
            <img src="{{ $person['photo'] }}" alt="" class="w-24 sm:w-32 aspect-[2/3] object-cover rounded-xl bg-neutral-800 shrink-0">
        @endif
        <div class="min-w-0">
            <h1 class="text-2xl font-bold" dir="auto">{{ $person['name'] }}</h1>
            <p class="text-sm text-neutral-400">{{ implode(' · ', array_filter([$person['department'], $person['birthday'] ? 'Born '.$person['birthday'] : null, $person['place']])) }}</p>
            @if ($person['bio'])
                <p class="text-sm text-neutral-300 mt-2 whitespace-pre-line" :class="bio ? '' : 'line-clamp-4'" dir="auto">{{ $person['bio'] }}</p>
                @if (mb_strlen($person['bio']) > 240)
                    <button type="button" @click="bio = !bio" class="text-sm text-accent mt-1" x-text="bio ? 'Less' : 'More'">More</button>
                @endif
            @endif
        </div>
    </div>

    <div class="flex items-center gap-2 mt-5 mb-4">
        @foreach (['all' => "All ({$total})", 'available' => "Available only ({$available})"] as $key => $label)
            <button type="button" @click="filter = @js($key)" class="px-3 py-1.5 rounded-full text-sm border"
                    :class="filter === @js($key) ? 'bg-accent text-neutral-950 border-accent' : 'border-neutral-700 text-neutral-300'">{{ $label }}</button>
        @endforeach
    </div>

    @forelse ($sections as $section)
        @php $availableHere = count(array_filter($section['works'], fn ($w) => $w['copies'])); @endphp
        <section class="mb-8" x-show="filter === 'all' || {{ $availableHere }} > 0">
            <h2 class="text-lg font-semibold mb-3">{{ $section['label'] }}
                <span class="text-sm text-neutral-500 font-normal" x-text="filter === 'all' ? {{ count($section['works']) }} : {{ $availableHere }}">{{ count($section['works']) }}</span>
            </h2>
            <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-7 gap-3">
                @foreach ($section['works'] as $work)
                    @php $n = count($work['copies']); @endphp
                    <button type="button" class="text-left select-none {{ $n ? '' : 'cursor-default' }}"
                            @if ($n) @click="options = @js($work)" @else x-show="filter === 'all'" @endif>
                        <div class="relative aspect-[2/3] rounded-xl overflow-hidden bg-neutral-800 ring-1 ring-white/5 {{ $n ? '' : 'opacity-40 grayscale' }}">
                            <div class="absolute inset-0 grid place-items-center p-2 text-center text-neutral-500 text-xs" dir="auto">{{ $work['title'] }}</div>
                            @if ($work['poster'])
                                <img src="{{ $work['poster'] }}" loading="lazy" alt="" class="absolute inset-0 w-full h-full object-cover" onerror="this.remove()">
                            @endif
                            @if ($n)
                                <span class="absolute bottom-1.5 left-1.5 right-1.5 text-center text-[11px] font-bold px-1.5 py-1 rounded-md bg-accent text-neutral-950">
                                    {{ $n === 1 ? 'Available' : "Available · {$n} options" }}
                                </span>
                            @endif
                        </div>
                        <p class="mt-1.5 text-sm leading-snug line-clamp-2 {{ $n ? '' : 'text-neutral-500' }}" dir="auto">{{ $work['title'] }}</p>
                        <p class="text-[11px] text-neutral-500 line-clamp-1">{{ implode(' · ', array_filter([$work['year'], implode(', ', $work['roles'])])) }}</p>
                        @unless ($n)
                            <p class="text-[11px] text-neutral-600">Not in catalogue</p>
                        @endunless
                    </button>
                @endforeach
            </div>
        </section>
    @empty
        <p class="text-neutral-500 text-center py-16">TMDB lists no movies or series for this person.</p>
    @endforelse

    {{-- Options sheet: every catalogue copy of one work --}}
    <div x-show="options" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-black/60" @click="options = null"></div>
    <div x-show="options" x-cloak x-transition:enter="transition duration-200" x-transition:enter-start="translate-y-full sm:translate-y-4 sm:opacity-0"
         role="dialog" aria-modal="true"
         class="fixed z-40 inset-x-0 bottom-0 sm:inset-x-auto sm:left-1/2 sm:-translate-x-1/2 sm:bottom-6 sm:w-[32rem] bg-neutral-900 border border-neutral-800 rounded-t-2xl sm:rounded-2xl shadow-2xl p-4 pb-[calc(1rem+env(safe-area-inset-bottom))] max-h-[85vh] overflow-y-auto">
        <template x-if="options">
            <div>
                <div class="w-10 h-1 rounded bg-neutral-700 mx-auto mb-3 sm:hidden"></div>
                <div class="flex items-start gap-3">
                    <img :src="options.poster" x-show="options.poster" alt="" class="w-12 aspect-[2/3] rounded object-cover bg-neutral-800">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold" dir="auto" x-text="options.title + (options.year ? ` (${options.year})` : '')"></p>
                        <p class="text-xs text-neutral-500" x-text="`${options.copies.length} ${options.copies.length === 1 ? 'copy' : 'copies'} in your catalogue · pick one`"></p>
                    </div>
                    <button type="button" @click="options = null" class="text-neutral-500 hover:text-neutral-200 p-1" aria-label="Close">✕</button>
                </div>
                <ul class="mt-4 space-y-2">
                    <template x-for="c in options.copies" :key="c.id">
                        <li class="rounded-xl border border-neutral-800 bg-neutral-950 p-3">
                            <div class="flex flex-wrap items-center gap-1.5 mb-1.5">
                                <template x-for="b in c.badges" :key="b">
                                    <span class="text-[11px] font-semibold px-1.5 py-0.5 rounded" :class="b === '4K' ? 'bg-accent text-neutral-950' : 'bg-neutral-800 text-neutral-200'" x-text="b"></span>
                                </template>
                            </div>
                            <p class="text-sm truncate" dir="auto" x-text="c.title"></p>
                            <p class="text-[11px] text-neutral-500 truncate" dir="auto" x-text="c.categories.join(' · ')"></p>
                            <div class="flex gap-2 mt-2.5">
                                <a :href="c.url" class="flex-1 text-center text-sm py-2 rounded-lg bg-neutral-800 hover:bg-neutral-700">Open</a>
                                <button type="button"
                                        @click="const t = options.type; options = null; $dispatch('open-download', { type: t, id: c.id, scope: t === 'movie' ? 'movie' : 'series' })"
                                        class="flex-1 flex items-center justify-center gap-1.5 text-sm py-2 rounded-lg bg-accent text-neutral-950 font-semibold">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>
                                    Download
                                </button>
                            </div>
                        </li>
                    </template>
                </ul>
            </div>
        </template>
    </div>
</div>
@endsection
