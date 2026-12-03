@extends('layouts.app')

@section('content')
    <div class="max-w-lg mx-auto text-center py-16" x-data>
        <h1 class="text-2xl font-bold">No catalogue yet</h1>
        @if ($has_json)
            <p class="text-neutral-400 mt-3">The movie and series lists are downloaded, but the search index hasn't been built yet. That takes a few seconds.</p>
            <button type="button" class="mt-6 px-6 py-3 rounded-xl bg-accent text-neutral-950 font-semibold"
                    @click="$dispatch('refresh-catalogue', 'index')">Build search index</button>
        @else
            <p class="text-neutral-400 mt-3">Download the movie and series lists from your IPTV provider to start. This can take a few minutes.</p>
            <button type="button" class="mt-6 px-6 py-3 rounded-xl bg-accent text-neutral-950 font-semibold"
                    @click="$dispatch('refresh-catalogue', 'assets')">Download catalogue</button>
        @endif
        <p class="text-xs text-neutral-600 mt-4">Progress shows at the top of the page.</p>
    </div>
@endsection
