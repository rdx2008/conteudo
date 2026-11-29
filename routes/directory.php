<?php

use App\Http\Controllers\Directory\DirectoryController;
use Illuminate\Support\Facades\Route;

// Portal de anúncios da rede (escopo P9).
Route::get('/', [DirectoryController::class, 'index'])->name('home');
Route::get('/anuncio/{slug}', [DirectoryController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('show');
Route::get('/ir/agendar/{slug}', [DirectoryController::class, 'book'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:shortener')
    ->name('book');
