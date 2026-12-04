@extends('layouts.app', ['pageTitle' => $category->name])

@section('content')
    <a href="{{ route($type === 'movie' ? 'movies' : 'series') }}" class="text-sm text-neutral-400 hover:text-accent">← {{ $type === 'movie' ? 'Movies' : 'Series' }}</a>
    <div class="flex items-baseline gap-3 mt-2 mb-5">
        <h1 class="text-2xl font-bold" dir="auto">{{ $category->name }} @isset($subtitle)<span class="font-normal text-neutral-500">{{ $subtitle }}</span>@endisset</h1>
        <span class="text-sm text-neutral-500 shrink-0">{{ number_format($category->count) }} titles</span>
    </div>
    <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-7 gap-3">
        @include('partials.grid-items')
    </div>
@endsection
