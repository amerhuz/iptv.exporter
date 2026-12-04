<!DOCTYPE html>
<html lang="en" class="h-full bg-neutral-950">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0a0a0a">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/icons/icon.svg" type="image/svg+xml">
    <link rel="icon" href="/icons/favicon-32.png" sizes="32x32" type="image/png">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <title>{{ isset($pageTitle) ? $pageTitle.' · ' : '' }}IPTV Exporter</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-neutral-950 text-neutral-100 font-sans antialiased">
@php
    $onSearch = request()->routeIs('search');
    $activeType = request()->routeIs('movies', 'movies.category') ? 'movie' : (request()->routeIs('series', 'series.category') ? 'series' : null);
    // Phones: the search box only shows on Home and Search (the tab bar has a Search tab); tablets/desktop always show it.
    $phoneSearch = $onSearch || request()->routeIs('home');
@endphp

<header class="sticky top-0 z-30 bg-neutral-950/90 backdrop-blur border-b border-neutral-800 pt-[env(safe-area-inset-top)]"
        x-data="refresher(@js(route('refresh.start')), @js(route('refresh.status')), @js(\App\Support\RefreshStatus::get()))"
        @refresh-catalogue.window="start($event.detail)">
    <div class="max-w-7xl mx-auto px-4 py-3 flex flex-wrap items-center gap-2 sm:gap-3">
        <a href="{{ route('home') }}" class="flex items-center gap-2 font-bold text-lg shrink-0 mr-1">
            <img src="/icons/icon.svg" alt="" class="w-8 h-8 rounded-lg ring-1 ring-white/10">
            <span>IPTV<span class="hidden sm:inline"> Exporter</span></span>
        </a>

        <form action="{{ route('search') }}" method="get" role="search"
              class="relative w-full sm:w-auto sm:flex-1 sm:max-w-xl order-last sm:order-none {{ $phoneSearch ? '' : 'hidden sm:block' }}"
              x-data="headerSearch(@js($onSearch ? request('q', '') : ''), @js(route('search')), @js($onSearch))"
              @submit="if ({{ $onSearch ? 'true' : 'false' }}) { $event.preventDefault(); go(); }">
            <svg class="w-5 h-5 absolute left-3 top-1/2 -translate-y-1/2 text-neutral-500 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input type="search" name="q" x-model="q" @input="changed()" dir="auto" autocomplete="off"
                   @if($onSearch) autofocus @endif
                   placeholder="Search movies & series… / ابحث عن فيلم أو مسلسل"
                   class="w-full bg-neutral-900 border border-neutral-800 focus:border-accent focus:outline-none rounded-xl pl-10 pr-3 py-2.5 text-base placeholder:text-neutral-500">
        </form>

        <nav class="ml-auto flex items-center gap-1.5 sm:gap-2">
            @foreach (['movie' => ['Movies', 'movies'], 'series' => ['Series', 'series']] as $key => [$label, $routeName])
                <a href="{{ route($routeName) }}"
                   class="hidden sm:flex items-center gap-1.5 text-sm font-medium px-3 py-2 rounded-lg transition {{ $activeType === $key ? 'bg-accent text-neutral-950' : 'bg-neutral-800 hover:bg-neutral-700' }}">
                    @if ($key === 'movie')
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 5v14M17 5v14M3 9h4M3 15h4M17 9h4M17 15h4"/></svg>
                    @else
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="6" width="18" height="12" rx="2"/><path d="M8 3l4 3 4-3"/></svg>
                    @endif
                    {{ $label }}
                </a>
            @endforeach
            {{-- Shown only when Chrome offers to install the app --}}
            <button type="button" x-data="installPrompt" x-show="canInstall" x-cloak @click="install()" title="Install app"
                    class="flex items-center gap-1.5 text-sm font-medium px-3 py-2 rounded-lg bg-accent text-neutral-950">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>
                <span>Install<span class="hidden md:inline"> app</span></span>
            </button>
            @if (filled(config('services.gopeed.base_url')))
                {{-- Gopeed downloads page; the badge counts unfinished files (downloading, queued, paused) --}}
                <a href="{{ route('downloads') }}" title="Gopeed downloads" x-data="gopeedBadge(@js(route('downloads.data')))"
                   class="relative flex items-center gap-2 text-sm px-3 py-2 rounded-lg transition {{ request()->routeIs('downloads') ? 'bg-neutral-700 ring-1 ring-[#5dc76c]/60' : 'bg-neutral-800 hover:bg-neutral-700' }}">
                    <img src="/icons/gopeed.svg" alt="" class="w-4 h-4">
                    <span class="hidden lg:inline">Downloads</span>
                    <span x-show="active" x-cloak x-text="active"
                          class="absolute -top-1.5 -right-1.5 min-w-[1.15rem] h-[1.15rem] px-1 rounded-full bg-[#5dc76c] text-neutral-950 text-[10px] font-bold grid place-items-center"></span>
                </a>
            @endif
            <button type="button" @click="start()" :disabled="running" title="Refresh catalogue"
                    class="flex items-center gap-2 text-sm px-3 py-2 rounded-lg bg-neutral-800 hover:bg-neutral-700 disabled:opacity-60">
                <svg class="w-4 h-4" :class="running && 'animate-spin'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 4v6h6M20 20v-6h-6M5 13a7 7 0 0012 4M19 11A7 7 0 007 7"/></svg>
                <span class="hidden lg:inline" x-text="running ? 'Refreshing…' : 'Refresh catalogue'">Refresh catalogue</span>
            </button>
            @if (filled(config('services.web.password')))
                <form action="{{ route('logout') }}" method="post">
                    @csrf
                    <button title="Log out" class="px-2 py-2 rounded-lg text-neutral-400 hover:text-neutral-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M15 17l5-5-5-5M20 12H9M12 21H5a2 2 0 01-2-2V5a2 2 0 012-2h7"/></svg>
                    </button>
                </form>
            @endif
        </nav>
    </div>

    {{-- Refresh progress --}}
    <div x-show="visible" x-cloak
         class="max-w-7xl mx-auto px-4 pb-3 text-xs">
        <div class="flex items-center gap-2">
            <span :class="{ 'text-neutral-400': running, 'text-emerald-400': status.state === 'done', 'text-red-400': status.state === 'failed' }"
                  x-text="status.message"></span>
            <button x-show="!running" @click="dismissed = true" class="ml-auto text-neutral-500 hover:text-neutral-200">✕</button>
        </div>
        <div x-show="running" class="mt-1 h-1 rounded bg-neutral-800 overflow-hidden">
            <div class="h-full bg-accent transition-all duration-700" :style="`width:${progress}%`"></div>
        </div>
    </div>
</header>

{{-- x-data makes Alpine directives (download buttons on cards etc.) work everywhere in the page --}}
<main class="max-w-7xl mx-auto px-4 pt-5 pb-[calc(5.5rem+env(safe-area-inset-bottom))] sm:pb-8" x-data>
    @yield('content')
</main>

@include('partials.tab-bar')

@include('partials.download-sheet')
</body>
</html>
