{{-- Bottom tab bar for phones only (below `sm`); tablets and desktop use the header links. --}}
@php
    $tabs = [
        ['Home', route('home'), request()->routeIs('home'), '<path d="M3 11l9-7 9 7v9a1 1 0 01-1 1h-5v-6h-6v6H4a1 1 0 01-1-1z"/>'],
        ['Movies', route('movies'), request()->routeIs('movies', 'movies.category', 'movie.show'), '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 5v14M17 5v14M3 9h4M3 15h4M17 9h4M17 15h4"/>'],
        ['Series', route('series'), request()->routeIs('series', 'series.category', 'series.show'), '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M8 3l4 3 4-3"/>'],
        ['Search', route('search'), request()->routeIs('search'), '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>'],
    ];
@endphp
<nav class="sm:hidden fixed inset-x-0 bottom-0 z-40 bg-neutral-950/95 backdrop-blur border-t border-neutral-800 pb-[env(safe-area-inset-bottom)] select-none"
     aria-label="Main">
    <ul class="grid grid-cols-4">
        @foreach ($tabs as [$label, $url, $active, $icon])
            <li>
                <a href="{{ $url }}" @if ($active) aria-current="page" @endif
                   class="flex flex-col items-center gap-0.5 pt-2 pb-1.5 text-[11px] font-medium {{ $active ? 'text-accent' : 'text-neutral-400 active:text-neutral-200' }}">
                    <span class="grid place-items-center w-14 h-7 rounded-full {{ $active ? 'bg-accent-soft' : '' }}">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">{!! $icon !!}</svg>
                    </span>
                    {{ $label }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
