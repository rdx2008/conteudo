<?php

use Illuminate\Support\Facades\Route;

// Site da plataforma (agência). Cadastro, pagamento e /minha-conta entram na Fase 3.

Route::view('/', 'platform.home')->name('home');
