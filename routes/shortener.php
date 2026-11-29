<?php

use App\Http\Controllers\Shortener\ResolveController;
use Illuminate\Support\Facades\Route;

// Encurtador da rede (escopo P10).
Route::get('/{slug?}', ResolveController::class)
    ->where('slug', '[A-Za-z0-9_-]+')
    ->middleware('throttle:shortener')
    ->name('resolve');
