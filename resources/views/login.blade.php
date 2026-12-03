<!DOCTYPE html>
<html lang="en" class="h-full bg-neutral-950">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in · IPTV Exporter</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-full grid place-items-center bg-neutral-950 text-neutral-100 font-sans antialiased p-4">
    <form method="post" action="{{ url('/login') }}" class="w-full max-w-sm bg-neutral-900 border border-neutral-800 rounded-2xl p-6 space-y-4">
        @csrf
        <div class="flex items-center gap-2 font-bold text-lg">
            <span class="w-8 h-8 rounded-lg bg-accent text-neutral-950 grid place-items-center">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M4 6h16v10H4zM8 19h8v-2H8z"/></svg>
            </span>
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
