{{-- Poster card. $item is a catalogue row (type, iptv_id, title, prefix, poster, rating). --}}
@php
    $isMovie = $item->type === 'movie';
    $url = $isMovie ? route('movie.show', $item->iptv_id) : route('series.show', $item->iptv_id);
    $label = $isMovie ? 'Download movie' : 'Download full series';
@endphp
<div class="group select-none">
    <a href="{{ $url }}" class="block relative aspect-[2/3] rounded-xl overflow-hidden bg-neutral-800 ring-1 ring-white/5">
        <div class="absolute inset-0 grid place-items-center p-2 text-center text-neutral-500 text-xs" dir="auto">{{ $item->title }}</div>
        @if ($item->poster)
            <img src="{{ $item->poster }}" loading="lazy" alt="" referrerpolicy="no-referrer"
                 class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition" onerror="this.remove()">
        @endif
        @if ($item->prefix)
            <span class="absolute top-1.5 left-1.5 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-black/70 text-neutral-200">{{ $item->prefix }}</span>
        @endif
        @if ($item->rating > 0)
            <span class="absolute top-1.5 right-1.5 text-[11px] font-semibold px-1.5 py-0.5 rounded bg-black/70 text-accent">★ {{ number_format($item->rating, 1) }}</span>
        @endif
        <button type="button" aria-label="{{ $label }}" title="{{ $label }}"
                @click.prevent.stop="$dispatch('open-download', { type: @js($item->type), id: {{ (int) $item->iptv_id }}, scope: @js($isMovie ? 'movie' : 'series') })"
                class="absolute bottom-1.5 right-1.5 z-10 flex items-center gap-1 rounded-full bg-accent text-neutral-950 shadow-lg active:scale-95 {{ $isMovie ? 'w-9 h-9 justify-center' : 'h-9 pl-2 pr-2.5 text-[11px] font-bold' }}">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>
            @unless ($isMovie) All @endunless
        </button>
    </a>
    <p class="mt-1.5 text-sm leading-snug line-clamp-2" dir="auto">{{ $item->title }}</p>
</div>
