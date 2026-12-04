<!DOCTYPE html>
<html lang="en" class="h-full bg-neutral-950">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0a0a0a">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/icons/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <title>Log in · IPTV Exporter</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full grid place-items-center bg-neutral-950 text-neutral-100 font-sans antialiased p-4">
    <form method="post" action="{{ url('/login') }}" class="w-full max-w-sm bg-neutral-900 border border-neutral-800 rounded-2xl p-6 space-y-4">
        @csrf
        <div class="flex items-center gap-2 font-bold text-lg">
            <img src="/icons/icon.svg" alt="" class="w-8 h-8 rounded-lg ring-1 ring-white/10">
            IPTV Exporter
        </div>
        <label class="block">
            <span class="text-sm text-neutral-400">Password</span>
            <input type="password" name="password" autofocus required autocomplete="current-password"
                   class="mt-1 w-full bg-neutral-950 border border-neutral-700 focus:border-accent focus:outline-none rounded-lg px-3 py-2.5">
        </label>
        @error('password')
            <p class="text-sm text-red-400">{{ $message }}</p>
        @enderror
        <button class="w-full py-2.5 rounded-xl bg-accent text-neutral-950 font-semibold">Log in</button>
    </form>
</body>
</html>
