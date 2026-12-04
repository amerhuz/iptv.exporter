@extends('layouts.app', ['pageTitle' => $name])

{{-- Names without a TMDB profile: series whose provider cast/director text mentions the name. --}}
@section('content')
    <h1 class="text-2xl font-bold" dir="auto">{{ $name }}</h1>
    <p class="text-sm text-neutral-500 mb-5">No TMDB profile for this name, so this lists series whose cast or director mentions it. Movies have no cast in the catalogue.</p>
    @if ($items->isEmpty())
        <p class="text-neutral-500 text-center py-16">No series mention this name.</p>
    @else
        <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-7 gap-3">
            @include('partials.grid-items', ['next' => null])
        </div>
    @endif
@endsection
