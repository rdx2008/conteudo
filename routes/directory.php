<?php

use App\Http\Controllers\AgeGateController;
use App\Http\Controllers\Directory\DirectoryController;
use Illuminate\Support\Facades\Route;

// Verificação de maior idade (resultado da selfie feita no celular).
Route::post('/verificar-idade', AgeGateController::class)->middleware('throttle:30,1')->name('age.verify');

// Portal de anúncios da rede (escopo P9).
Route::get('/', [DirectoryController::class, 'index'])->name('home');
// Perto de mim: mapa com as profissionais que escolheram aparecer (centro do bairro).
Route::get('/perto-de-mim', [DirectoryController::class, 'map'])->name('map');
Route::get('/buscar', [DirectoryController::class, 'search'])->middleware('throttle:shortener')->name('search');
// Sugestões de cidade enquanto digita (busca do topo, do menu e da home).
Route::get('/cidades', [DirectoryController::class, 'cities'])->middleware('throttle:120,1')->name('cities');
Route::get('/anuncio/{slug}', [DirectoryController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('show');

Route::get('/ir/agendar/{slug}', [DirectoryController::class, 'book'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:shortener')
    ->name('book');
Route::get('/ir/whatsapp/{slug}', [DirectoryController::class, 'whatsapp'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:shortener')
    ->name('whatsapp');

// "Me avise quando ela estiver disponível": confirma pelo WhatsApp antes de valer.
Route::post('/anuncio/{slug}/avisar', [DirectoryController::class, 'alertStore'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:public-booking')
    ->name('alerts.store');
// Confirmar e parar pedem um toque no botão (POST): a prévia de link do
// WhatsApp abre o GET sozinha e não pode confirmar por ninguém.
Route::get('/avisos/confirmar/{token}', [DirectoryController::class, 'alertConfirmForm'])
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:shortener')
    ->name('alerts.confirm');
Route::post('/avisos/confirmar/{token}', [DirectoryController::class, 'alertConfirm'])
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:shortener')
    ->name('alerts.confirm.store');
Route::get('/avisos/parar/{token}', [DirectoryController::class, 'alertStop'])
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:shortener')
    ->name('alerts.stop');
Route::post('/avisos/parar/{token}', [DirectoryController::class, 'alertStopAll'])
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:shortener')
    ->name('alerts.stop.all');

// Avaliação: só com o link do atendimento concluído (token da reserva).
Route::get('/anuncio/{slug}/avaliar/{token}', [DirectoryController::class, 'reviewForm'])
    ->where(['slug' => '[a-z0-9-]+', 'token' => '[A-Za-z0-9]{20,64}'])
    ->name('review');
Route::post('/anuncio/{slug}/avaliar/{token}', [DirectoryController::class, 'reviewStore'])
    ->where(['slug' => '[a-z0-9-]+', 'token' => '[A-Za-z0-9]{20,64}'])
    ->middleware('throttle:public-booking')
    ->name('review.store');

Route::get('/sitemap.xml', [DirectoryController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [DirectoryController::class, 'robots'])->name('robots');

// Páginas por cidade, bairro e tipo: /sorocaba-sp, /sorocaba-sp/centro e
// /sorocaba-sp/tipo/nuru. Por último, para não capturar as rotas acima.
Route::get('/{city}/tipo/{type}', [DirectoryController::class, 'type'])
    ->where(['city' => '[a-z0-9-]+-[a-z]{2}', 'type' => '[a-z0-9-]+'])
    ->name('city.type');
Route::get('/{city}/{neighborhood}', [DirectoryController::class, 'neighborhood'])
    ->where(['city' => '[a-z0-9-]+-[a-z]{2}', 'neighborhood' => '[a-z0-9-]+'])
    ->name('city.neighborhood');
Route::get('/{city}', [DirectoryController::class, 'city'])
    ->where('city', '[a-z0-9-]+-[a-z]{2}')
    ->name('city');
