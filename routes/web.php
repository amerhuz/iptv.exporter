<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

/*
Route::get('/test', function () {
    return view('botman');
});

Route::match(['get', 'post'], '/botman', 'App\Http\Controllers\BotManController@handle');
*/
