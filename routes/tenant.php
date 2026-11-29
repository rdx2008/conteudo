<?php

use App\Enums\Module;
use App\Http\Controllers\Painel\DashboardController;
use App\Http\Controllers\Painel\ModulePageController;
use App\Http\Controllers\Tenant\AuthController;
use App\Http\Controllers\Tenant\SiteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotas do site de uma profissional
|--------------------------------------------------------------------------
|
| Já estão dentro do middleware "tenant": o CurrentTenant está definido.
|
*/

// Site público: fora do ar se a profissional não estiver em dia.
Route::middleware('tenant.available')->group(function (): void {
    Route::get('/', SiteController::class)->name('tenant.site');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/entrar', [AuthController::class, 'show'])->name('login');
    Route::post('/entrar', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::post('/sair', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

/*
| Painel da profissional. Continua acessível com a assinatura suspensa:
| ela precisa entrar para ver o aviso e regularizar. Os módulos é que
| ficam bloqueados.
*/
Route::prefix('painel')
    ->middleware(['auth', 'tenant.member'])
    ->name('painel.')
    ->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');

        $modulePaths = [
            Module::Scheduling->value => 'agenda',
            Module::Packages->value => 'pacotes',
            Module::Vip->value => 'vip',
            Module::Vault->value => 'packs',
            Module::Streaming->value => 'video',
            Module::Bio->value => 'links',
            Module::Directory->value => 'anuncio',
        ];

        foreach ($modulePaths as $module => $path) {
            Route::get('/'.$path, ModulePageController::class)
                ->defaults('module', $module)
                ->middleware('module:'.$module)
                ->name('module.'.$module);
        }
    });
