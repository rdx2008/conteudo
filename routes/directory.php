<?php

use App\Http\Controllers\Directory\DirectoryController;
use Illuminate\Support\Facades\Route;

// Portal de anúncios da rede (escopo P9).
Route::get('/', [DirectoryController::class, 'index'])->name('home');
Route::get('/buscar', [DirectoryController::class, 'search'])->middleware('throttle:shortener')->name('search');
Route::get('/anuncio/{slug}', [DirectoryController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('show');

Route::get('/ir/agendar/{slug}', [DirectoryController::class, 'book'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:shortener')
    ->name('book');
Route::get('/ir/whatsapp/{slug}', [DirectoryController::class, 'whatsapp'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:shortener')
    ->name('whatsapp');

// Avaliação: só com o link do atendimento concluído (token da reserva).
Route::get('/anuncio/{slug}/avaliar/{token}', [DirectoryController::class, 'reviewForm'])
    ->where(['slug' => '[a-z0-9-]+', 'token' => '[A-Za-z0-9]{20,64}'])
    ->name('review');
Route::post('/anuncio/{slug}/avaliar/{token}', [DirectoryController::class, 'reviewStore'])
    ->where(['slug' => '[a-z0-9-]+', 'token' => '[A-Za-z0-9]{20,64}'])
    ->middleware('throttle:public-booking')
    ->name('review.store');

// Página da cidade: /sorocaba-sp. Por último, para não capturar as rotas acima.
Route::get('/{city}', [DirectoryController::class, 'city'])
    ->where('city', '[a-z0-9-]+-[a-z]{2}')
    ->name('city');
