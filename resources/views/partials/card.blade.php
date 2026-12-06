{{-- Poster card. $item is a catalogue row (type, iptv_id, title, prefix, poster, rating).
     No download button here: downloads start on the detail page, after its automatic Jellyfin check. --}}
@php
    $isMovie = $item->type === 'movie';
    $url = $isMovie ? route('movie.show', $item->iptv_id) : route('series.show', $item->iptv_id);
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
    </a>
    <p class="mt-1.5 text-sm leading-snug line-clamp-2" dir="auto">{{ $item->title }}</p>
</div>
