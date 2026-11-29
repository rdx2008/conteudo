<?php

use Illuminate\Support\Facades\Route;

// Encurtador da rede. Resolução de slug e contagem de cliques entram na Fase 7.
// Por enquanto a raiz e qualquer slug levam ao site da plataforma.

Route::get('/{slug?}', fn () => redirect()->away('https://'.config('platform.hosts.platform')))
    ->where('slug', '[A-Za-z0-9_-]+')
    ->name('resolve');
