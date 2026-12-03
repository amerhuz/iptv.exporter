{{-- One horizontal poster row per category, followed by "Show more categories". --}}
@foreach ($rows as $row)
    @php $categoryUrl = route($type === 'movie' ? 'movies.category' : 'series.category', $row['category']->id); @endphp
    <section class="mb-7">
        <div class="flex items-baseline gap-3 mb-3">
            <h2 class="text-base sm:text-lg font-semibold min-w-0 truncate" dir="auto">
                <a href="{{ $categoryUrl }}" class="hover:text-accent">{{ $row['category']->name }}</a>
            </h2>
            <span class="text-xs text-neutral-500 shrink-0">{{ number_format($row['category']->count) }}</span>
            <a class="ml-auto text-sm text-accent shrink-0" href="{{ $categoryUrl }}">See all →</a>
        </div>
        <div class="flex gap-3 overflow-x-auto no-scrollbar scroll-px-4 snap-x -mx-4 px-4 pb-2">
            @foreach ($row['items'] as $item)
                <div class="snap-start shrink-0 w-28 sm:w-36">@include('partials.card', ['item' => $item])</div>
            @endforeach
        </div>
    </section>
@endforeach
@if ($next)
    <div x-data="loadMore(@js($next))">
        <button type="button" @click="more()" :disabled="loading"
                class="w-full py-3 rounded-xl border border-neutral-800 text-sm text-neutral-300 hover:bg-neutral-900 disabled:opacity-60">
            <span x-text="loading ? 'Loading…' : @js('Show more categories ('.$remaining.' left)')">Show more categories ({{ $remaining }} left)</span>
        </button>
    </div>
@endif
@if ($rows->isEmpty())
    <p class="text-neutral-500 text-center py-16">No category matches.</p>
@endif
