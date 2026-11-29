<?php

use Illuminate\Support\Facades\Route;

// Portal de anúncios da rede. Listagem, perfil e /ir/agendar entram na Fase 7.

Route::view('/', 'directory.home')->name('home');
