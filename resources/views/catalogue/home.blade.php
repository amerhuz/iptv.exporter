@extends('layouts.app')

@section('content')
    <p class="text-xs text-neutral-500 mb-4">
        @if ($indexed_at) Catalogue updated {{ \Illuminate\Support\Carbon::createFromTimestamp($indexed_at)->diffForHumans() }} · @endif
        {{ number_format($totals['movie'] ?? 0) }} movies · {{ number_format($totals['series'] ?? 0) }} series
    </p>

    @foreach ([['Latest movies', $movies, route('movies')], ['Latest series', $series, route('series')]] as [$label, $items, $allUrl])
        <section class="mb-8">
            <div class="flex items-baseline justify-between mb-3">
                <h2 class="text-lg font-semibold">{{ $label }}</h2>
                <a class="text-sm text-accent" href="{{ $allUrl }}">See all →</a>
            </div>
            <div class="flex gap-3 overflow-x-auto no-scrollbar scroll-px-4 snap-x snap-mandatory -mx-4 px-4 pb-2">
                @foreach ($items as $item)
                    <div class="snap-start shrink-0 w-32 sm:w-40">@include('partials.card', ['item' => $item])</div>
                @endforeach
            </div>
        </section>
    @endforeach
@endsection
