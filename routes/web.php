<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\DownloadsController;
use App\Http\Controllers\JellyfinController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\RefreshController;
use App\Http\Middleware\RequireWebPassword;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware(RequireWebPassword::class)->group(function () {
    Route::get('/', [CatalogueController::class, 'home'])->name('home');
    Route::get('/search', [CatalogueController::class, 'search'])->name('search');

    Route::get('/movies', [CatalogueController::class, 'browse'])->defaults('type', 'movie')->name('movies');
    Route::get('/movies/category/{id}', [CatalogueController::class, 'category'])->defaults('type', 'movie')->name('movies.category');
    Route::get('/movies/genre/{slug}', [CatalogueController::class, 'genre'])->defaults('type', 'movie')->name('movies.genre');
    Route::get('/movie/{id}', [CatalogueController::class, 'show'])->defaults('type', 'movie')->whereNumber('id')->name('movie.show');

    Route::get('/series', [CatalogueController::class, 'browse'])->defaults('type', 'series')->name('series');
    Route::get('/series/category/{id}', [CatalogueController::class, 'category'])->defaults('type', 'series')->name('series.category');
    Route::get('/series/genre/{slug}', [CatalogueController::class, 'genre'])->defaults('type', 'series')->name('series.genre');
    Route::get('/series/{id}', [CatalogueController::class, 'show'])->defaults('type', 'series')->whereNumber('id')->name('series.show');

    Route::get('/person/{id}', [PersonController::class, 'show'])->whereNumber('id')->name('person.show');
    Route::get('/people', [PersonController::class, 'byName'])->name('person.name');

    Route::post('/download/preview', [DownloadController::class, 'preview'])->name('download.preview');
    Route::post('/download', [DownloadController::class, 'store'])->name('download.store');
    Route::get('/downloads', [DownloadsController::class, 'index'])->name('downloads');
    Route::get('/downloads/data', [DownloadsController::class, 'data'])->name('downloads.data');
    Route::post('/jellyfin/check', [JellyfinController::class, 'check'])->name('jellyfin.check');

    Route::post('/catalogue/refresh', [RefreshController::class, 'start'])->name('refresh.start');
    Route::get('/catalogue/status', [RefreshController::class, 'status'])->name('refresh.status');
});

/*
Route::get('/test', function () {
    return view('botman');
});

Route::match(['get', 'post'], '/botman', 'App\Http\Controllers\BotManController@handle');
*/
