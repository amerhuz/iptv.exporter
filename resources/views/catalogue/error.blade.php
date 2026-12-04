@extends('layouts.app')

@section('content')
    <div class="max-w-lg mx-auto text-center py-16">
        <h1 class="text-2xl font-bold">Something went wrong</h1>
        <p class="text-neutral-400 mt-3" dir="auto">{{ $message }}</p>
        <div class="mt-6 flex justify-center gap-3">
            <button type="button" onclick="location.reload()" class="px-5 py-2.5 rounded-xl bg-accent text-neutral-950 font-semibold">Try again</button>
            <a href="{{ route('home') }}" class="px-5 py-2.5 rounded-xl bg-neutral-800">Home</a>
        </div>
    </div>
@endsection
