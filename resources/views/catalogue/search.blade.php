@extends('layouts.app', ['pageTitle' => $query !== '' ? 'Search: '.$query : 'Search'])

@section('content')
    <div x-data="searchResults(@js(route('search')))" @search-query.window="load($event.detail)">
        <div x-ref="results" :class="loading && 'opacity-50 transition'">
            @include('catalogue.search-results')
        </div>
    </div>
@endsection
