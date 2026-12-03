@if ($query === '')
    <p class="text-neutral-500 text-center py-16">Type a movie or series name in English or Arabic.</p>
@else
    <div class="flex items-center gap-2 mb-4">
        @foreach (['movie' => 'Movies', 'series' => 'Series'] as $key => $label)
            <a href="{{ route('search', ['q' => $query, 'type' => $key]) }}"
               class="px-4 py-1.5 rounded-full text-sm font-medium border {{ $type === $key ? 'bg-accent text-neutral-950 border-accent' : 'border-neutral-700 text-neutral-300' }}">
                {{ $label }} <span class="opacity-70">({{ number_format($counts[$key]) }})</span>
            </a>
        @endforeach
    </div>
    @if ($results['total'] === 0)
        <p class="text-neutral-500 text-center py-16">No results for “<bdi>{{ $query }}</bdi>”.</p>
    @else
        <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-7 gap-3">
            @include('partials.grid-items')
        </div>
    @endif
@endif
