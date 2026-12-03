{{-- Cards for a poster grid, followed by a "Load more" button when there is a next page. --}}
@foreach ($items as $item)
    @include('partials.card', ['item' => $item])
@endforeach
@if ($next)
    <div class="col-span-full" x-data="loadMore(@js($next . (str_contains($next, '?') ? '&' : '?') . 'partial=1'))">
        <button type="button" @click="more()" :disabled="loading"
                class="w-full py-3 mt-2 rounded-xl border border-neutral-800 text-sm text-neutral-300 hover:bg-neutral-900 disabled:opacity-60">
            <span x-text="loading ? 'Loading…' : 'Load more'">Load more</span>
        </button>
    </div>
@endif
