<?php

use App\Enums\Module;
use App\Http\Controllers\Painel\AgendaController;
use App\Http\Controllers\Painel\AvailabilityController;
use App\Http\Controllers\Painel\CustomerController;
use App\Http\Controllers\Painel\DashboardController;
use App\Http\Controllers\Painel\ModulePageController;
use App\Http\Controllers\Painel\ServiceController;
use App\Http\Controllers\Tenant\AuthController;
use App\Http\Controllers\Tenant\PublicBookingController;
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

    // Agendamento pelo site e autoatendimento pelo link (escopo C2).
    Route::middleware('module:'.Module::Scheduling->value)->group(function (): void {
        Route::get('/agendar', [PublicBookingController::class, 'index'])->name('booking.index');
        Route::post('/agendar', [PublicBookingController::class, 'store'])
            ->middleware('throttle:public-booking')
            ->name('booking.store');

        Route::get('/reserva/{token}', [PublicBookingController::class, 'manage'])->name('booking.manage');
        Route::post('/reserva/{token}/cancelar', [PublicBookingController::class, 'cancel'])
            ->middleware('throttle:public-booking')
            ->name('booking.cancel');
        Route::post('/reserva/{token}/aceitar', [PublicBookingController::class, 'accept'])
            ->middleware('throttle:public-booking')
            ->name('booking.accept');
    });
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

        // Agenda (módulo base scheduling): agenda, clientes, serviços e horários.
        Route::middleware('module:'.Module::Scheduling->value)->group(function (): void {
            Route::get('/agenda', [AgendaController::class, 'index'])->name('module.scheduling');
            Route::get('/agenda/horarios-livres', [AgendaController::class, 'slots'])->name('agenda.slots');
            Route::post('/agenda', [AgendaController::class, 'store'])->name('agenda.store');
            Route::get('/agenda/{booking}', [AgendaController::class, 'show'])->name('agenda.show');
            Route::post('/agenda/{booking}/{action}', [AgendaController::class, 'action'])
                ->whereIn('action', AgendaController::actionNames())
                ->name('agenda.action');

            Route::get('/clientes', [CustomerController::class, 'index'])->name('customers.index');
            Route::post('/clientes', [CustomerController::class, 'store'])->name('customers.store');
            Route::get('/clientes/{customer}', [CustomerController::class, 'show'])->name('customers.show');
            Route::put('/clientes/{customer}', [CustomerController::class, 'update'])->name('customers.update');
            Route::post('/clientes/{customer}/creditos', [CustomerController::class, 'adjustCredit'])->name('customers.credit');
            Route::post('/clientes/{customer}/bloqueio', [CustomerController::class, 'block'])->name('customers.block');

            Route::get('/servicos', [ServiceController::class, 'index'])->name('services.index');
            Route::post('/servicos', [ServiceController::class, 'store'])->name('services.store');
            Route::put('/servicos/{service}', [ServiceController::class, 'update'])->name('services.update');
            Route::delete('/servicos/{service}', [ServiceController::class, 'destroy'])->name('services.destroy');

            Route::get('/horarios', [AvailabilityController::class, 'index'])->name('availability.index');
            Route::put('/horarios/semana', [AvailabilityController::class, 'updateHours'])->name('availability.hours');
            Route::post('/horarios/bloqueios', [AvailabilityController::class, 'storeBlock'])->name('availability.blocks.store');
            Route::delete('/horarios/bloqueios/{block}', [AvailabilityController::class, 'destroyBlock'])->name('availability.blocks.destroy');
            Route::put('/horarios/configuracoes', [AvailabilityController::class, 'updateSettings'])->name('availability.settings');
        });

        // Demais módulos: página provisória até a fase de cada um.
        $modulePaths = [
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
