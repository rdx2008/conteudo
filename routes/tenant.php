<?php

use App\Domains\Site\SiteTemplates;
use App\Enums\Module;
use App\Http\Controllers\AgeGateController;
use App\Http\Controllers\Painel\AgendaController;
use App\Http\Controllers\Painel\AvailabilityController;
use App\Http\Controllers\Painel\CampaignController;
use App\Http\Controllers\Painel\CustomerController;
use App\Http\Controllers\Painel\DashboardController;
use App\Http\Controllers\Painel\DirectoryController as PainelDirectoryController;
use App\Http\Controllers\Painel\DomainController;
use App\Http\Controllers\Painel\ImpersonationController;
use App\Http\Controllers\Painel\LinksController;
use App\Http\Controllers\Painel\PackageController;
use App\Http\Controllers\Painel\PaymentSettingsController;
use App\Http\Controllers\Painel\ReportController;
use App\Http\Controllers\Painel\SafetyController;
use App\Http\Controllers\Painel\ServiceController;
use App\Http\Controllers\Painel\SiteController as PainelSiteController;
use App\Http\Controllers\Painel\SubscriptionController;
use App\Http\Controllers\Painel\VaultController as PainelVaultController;
use App\Http\Controllers\Painel\VideoController;
use App\Http\Controllers\Painel\VipController;
use App\Http\Controllers\Painel\WaitlistController;
use App\Http\Controllers\Painel\WhatsAppController;
use App\Http\Controllers\Tenant\AccountController;
use App\Http\Controllers\Tenant\AuthController;
use App\Http\Controllers\Tenant\CalendarFeedController;
use App\Http\Controllers\Tenant\CheckoutController;
use App\Http\Controllers\Tenant\LinkPageController;
use App\Http\Controllers\Tenant\PasswordResetController;
use App\Http\Controllers\Tenant\PublicBookingController;
use App\Http\Controllers\Tenant\RoomController;
use App\Http\Controllers\Tenant\SafetyLinkController;
use App\Http\Controllers\Tenant\ShopController;
use App\Http\Controllers\Tenant\SiteController;
use App\Http\Controllers\Tenant\SitemapController;
use App\Http\Controllers\Tenant\VaultController;
use App\Http\Controllers\Tenant\VideoShopController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotas do site de uma profissional
|--------------------------------------------------------------------------
|
| Já estão dentro do middleware "tenant": o CurrentTenant está definido.
|
*/

// Agenda da profissional no celular (.ics com link secreto).
Route::get('/calendario/{token}.ics', CalendarFeedController::class)
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:60,1')
    ->name('calendar.feed');

// Contato de confiança: link do atendimento que chega no WhatsApp dela.
// Fica no ar mesmo com o site suspenso: é segurança.
Route::prefix('seguranca/{token}')
    ->where(['token' => '[A-Za-z0-9]{48}'])
    ->middleware('throttle:30,1')
    ->group(function (): void {
        Route::get('/', [SafetyLinkController::class, 'show'])->name('safety.show');
        Route::post('/ok', [SafetyLinkController::class, 'ok'])->name('safety.ok');
        Route::post('/ajuda', [SafetyLinkController::class, 'help'])->name('safety.help');
    });

// Site público: fora do ar se a profissional não estiver em dia.
Route::middleware(['tenant.available', 'locale', 'age'])->group(function (): void {
    // Verificação de maior idade (resultado da selfie feita no celular).
    Route::post('/verificar-idade', AgeGateController::class)->middleware('throttle:30,1')->name('age.verify');

    Route::get('/', SiteController::class)->name('tenant.site');
    Route::get('/sitemap.xml', SitemapController::class)->name('tenant.sitemap');

    // Link na bio (escopo T13). O slug é opcional: /l basta.
    Route::get('/l/{slug?}', LinkPageController::class)
        ->where('slug', '[A-Za-z0-9_-]+')
        ->name('links.show');

    // Agendamento pelo site e autoatendimento pelo link (escopo C2).
    Route::middleware('module:'.Module::Scheduling->value)->group(function (): void {
        Route::get('/agendar', [PublicBookingController::class, 'index'])->name('booking.index');
        Route::post('/agendar', [PublicBookingController::class, 'store'])
            ->middleware('throttle:public-booking')
            ->name('booking.store');

        Route::post('/agendar/lista-de-espera', [PublicBookingController::class, 'waitlist'])
            ->middleware('throttle:public-booking')
            ->name('booking.waitlist');

        Route::get('/reserva/{token}', [PublicBookingController::class, 'manage'])->name('booking.manage');
        Route::post('/reserva/{token}/cancelar', [PublicBookingController::class, 'cancel'])
            ->middleware('throttle:public-booking')
            ->name('booking.cancel');
        Route::post('/reserva/{token}/aceitar', [PublicBookingController::class, 'accept'])
            ->middleware('throttle:public-booking')
            ->name('booking.accept');
        Route::get('/confirmar/{token}', [PublicBookingController::class, 'confirmShow'])->name('booking.confirm');
        Route::post('/confirmar/{token}', [PublicBookingController::class, 'confirmStore'])
            ->middleware('throttle:public-booking')
            ->name('booking.confirm.store');
        Route::post('/reserva/{token}/pagar', [CheckoutController::class, 'forBooking'])
            ->middleware('throttle:checkout')
            ->name('booking.pay');

        // Checkout (escopo T9): Pix na página, cartão na página segura do Asaas.
        Route::get('/checkout/{token}', [CheckoutController::class, 'show'])->name('checkout.show');
        Route::post('/checkout/{token}', [CheckoutController::class, 'pay'])
            ->middleware('throttle:checkout')
            ->name('checkout.pay');
        Route::get('/checkout/{token}/status', [CheckoutController::class, 'status'])->name('checkout.status');
    });

    // Área do cliente (escopo C1): entrada por link mágico.
    Route::get('/conta/entrar', [AccountController::class, 'login'])->name('account.login');
    Route::post('/conta/entrar', [AccountController::class, 'sendLink'])->middleware('throttle:customer-login')->name('account.login.send');
    Route::get('/conta/acesso/{customer}', [AccountController::class, 'access'])->middleware('signed:relative')->name('account.access');
    Route::post('/conta/acesso/{customer}', [AccountController::class, 'accessConfirm'])->middleware(['signed:relative', 'throttle:customer-login'])->name('account.access.confirm');
    Route::get('/conta/mensagens/{customer}', [AccountController::class, 'optOut'])->middleware('signed:relative')->name('account.optout');
    Route::post('/conta/mensagens/{customer}', [AccountController::class, 'optOutConfirm'])->middleware('signed:relative')->name('account.optout.confirm');
    Route::middleware('customer')->group(function (): void {
        Route::get('/conta', [AccountController::class, 'index'])->name('account.index');
        Route::post('/conta/sair', [AccountController::class, 'logout'])->name('account.logout');
        Route::get('/conta/meus-dados', [AccountController::class, 'exportData'])->name('account.export');
        Route::post('/conta/whatsapp', [AccountController::class, 'whatsapp'])->name('account.whatsapp');
        Route::delete('/conta', [AccountController::class, 'destroy'])->name('account.destroy');
    });

    // Pacotes de crédito (escopo T8).
    Route::middleware('module:'.Module::Packages->value)->group(function (): void {
        Route::get('/pacotes', [ShopController::class, 'packages'])->name('shop.packages');
        Route::post('/pacotes/{package}/comprar', [ShopController::class, 'buyPackage'])->middleware('throttle:checkout')->name('shop.packages.buy');
    });

    // Planos VIP (escopo T10).
    Route::middleware('module:'.Module::Vip->value)->group(function (): void {
        Route::get('/vip', [ShopController::class, 'vip'])->name('shop.vip');
        Route::post('/vip/{plan}/assinar', [ShopController::class, 'buyVip'])->middleware('throttle:checkout')->name('shop.vip.buy');
    });

    // Vídeo chamada (escopo T12): minutos e sala Jitsi.
    Route::middleware('module:'.Module::Streaming->value)->group(function (): void {
        Route::get('/video', [VideoShopController::class, 'index'])->name('video.index');
        Route::post('/video/pacotes/{pack}/comprar', [VideoShopController::class, 'buy'])->middleware('throttle:checkout')->name('video.packs.buy');

        Route::get('/sala/{session}', [RoomController::class, 'show'])->name('room.show');
        Route::post('/sala/{session}/entrar', [RoomController::class, 'join'])->name('room.join');
        Route::post('/sala/{session}/pulso', [RoomController::class, 'heartbeat'])->name('room.heartbeat');
        Route::post('/sala/{session}/encerrar', [RoomController::class, 'end'])->name('room.end');
    });

    // Packs +18 (escopo T11): nada aparece antes da confirmação de idade.
    Route::middleware('module:'.Module::Vault->value)->group(function (): void {
        Route::get('/packs/idade', [VaultController::class, 'gate'])->name('vault.gate');
        Route::post('/packs/idade', [VaultController::class, 'confirmAge'])->middleware('throttle:public-booking')->name('vault.age');
        Route::get('/packs', [VaultController::class, 'index'])->name('vault.index');
        Route::get('/packs/midia/{media}', [VaultController::class, 'media'])->middleware('signed:relative')->name('vault.media');
        Route::get('/packs/{item}', [VaultController::class, 'show'])->whereNumber('item')->name('vault.show');
        Route::post('/packs/{item}/comprar', [VaultController::class, 'buy'])->middleware('throttle:checkout')->name('vault.buy');
        Route::post('/packs/{item}/favoritar', [VaultController::class, 'favorite'])->middleware('customer')->name('vault.favorite');
    });
});

Route::middleware('guest')->group(function (): void {
    Route::get('/entrar', [AuthController::class, 'show'])->name('login');
    Route::post('/entrar', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');

    // Esqueci minha senha (link por e-mail, só para a equipe deste site).
    Route::get('/esqueci-a-senha', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/esqueci-a-senha', [PasswordResetController::class, 'send'])->middleware('throttle:login')->name('password.email');
    Route::get('/nova-senha/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/nova-senha', [PasswordResetController::class, 'update'])->middleware('throttle:login')->name('password.update');
});

Route::post('/sair', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

// "Entrar como" do super admin: link de uso único vindo do admin.
Route::get('/painel/acesso-admin/{nonce}', [ImpersonationController::class, 'enter'])->middleware('signed:relative')->name('impersonate.enter');
Route::post('/painel/sair-do-modo-admin', [ImpersonationController::class, 'leave'])->middleware('auth')->name('impersonate.leave');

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

        // Segurança: fora do bloqueio por módulo e da suspensão.
        Route::get('/seguranca', [SafetyController::class, 'index'])->name('safety.index');
        Route::put('/seguranca', [SafetyController::class, 'update'])->name('safety.update');

        // Assinatura: fora do bloqueio por módulo, para a suspensa poder pagar.
        Route::get('/assinatura', [SubscriptionController::class, 'index'])->name('subscription.index');
        Route::post('/assinatura/cancelar', [SubscriptionController::class, 'cancel'])->name('subscription.cancel');
        Route::post('/assinatura/retomar', [SubscriptionController::class, 'resume'])->name('subscription.resume');

        // Agenda (módulo base scheduling): agenda, clientes, serviços e horários.
        Route::middleware('module:'.Module::Scheduling->value)->group(function (): void {
            Route::get('/agenda', [AgendaController::class, 'index'])->name('module.scheduling');
            Route::get('/agenda/horarios-livres', [AgendaController::class, 'slots'])->name('agenda.slots');
            Route::post('/agenda/calendario', [AgendaController::class, 'calendar'])->name('agenda.calendar');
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
            Route::get('/clientes/{customer}/dados', [CustomerController::class, 'exportData'])->name('customers.export');
            Route::delete('/clientes/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');

            // Lista de espera da agenda (Fase 11).
            Route::get('/lista-de-espera', [WaitlistController::class, 'index'])->name('waitlist.index');
            Route::delete('/lista-de-espera/{entry}', [WaitlistController::class, 'destroy'])->whereNumber('entry')->name('waitlist.destroy');

            // Campanhas e reativação de clientes (Fase 11).
            Route::get('/campanhas', [CampaignController::class, 'index'])->name('campaigns.index');
            Route::put('/campanhas/reativacao', [CampaignController::class, 'reactivation'])->name('campaigns.reactivation');
            Route::post('/campanhas', [CampaignController::class, 'store'])->middleware('throttle:checkout')->name('campaigns.store');

            // Relatórios (escopo T16).
            Route::get('/relatorios', [ReportController::class, 'index'])->name('reports.index');
            Route::get('/relatorios/clientes.csv', [ReportController::class, 'customersCsv'])->name('reports.customers');
            Route::get('/relatorios/faturamento.csv', [ReportController::class, 'revenueCsv'])->name('reports.revenue');

            Route::get('/servicos', [ServiceController::class, 'index'])->name('services.index');
            Route::post('/servicos', [ServiceController::class, 'store'])->name('services.store');
            Route::put('/servicos/{service}', [ServiceController::class, 'update'])->name('services.update');
            Route::delete('/servicos/{service}', [ServiceController::class, 'destroy'])->name('services.destroy');

            Route::get('/horarios', [AvailabilityController::class, 'index'])->name('availability.index');
            Route::put('/horarios/semana', [AvailabilityController::class, 'updateHours'])->name('availability.hours');
            Route::post('/horarios/bloqueios', [AvailabilityController::class, 'storeBlock'])->name('availability.blocks.store');
            Route::delete('/horarios/bloqueios/{block}', [AvailabilityController::class, 'destroyBlock'])->name('availability.blocks.destroy');
            Route::put('/horarios/configuracoes', [AvailabilityController::class, 'updateSettings'])->name('availability.settings');

            Route::get('/pagamentos', [PaymentSettingsController::class, 'index'])->name('payments.index');
            Route::post('/pagamentos/conta', [PaymentSettingsController::class, 'connect'])
                ->middleware('throttle:checkout')
                ->name('payments.connect');
            Route::put('/pagamentos/metodos', [PaymentSettingsController::class, 'methods'])->name('payments.methods');
            Route::put('/pagamentos/discricao', [PaymentSettingsController::class, 'discretion'])->name('payments.discretion');
            Route::delete('/pagamentos/conta', [PaymentSettingsController::class, 'disconnect'])->name('payments.disconnect');

            // WhatsApp e avisos (escopo T14 e T15).
            Route::get('/whatsapp', [WhatsAppController::class, 'index'])->name('whatsapp.index');
            Route::post('/whatsapp/qr', [WhatsAppController::class, 'qr'])->middleware('throttle:checkout')->name('whatsapp.qr');
            Route::get('/whatsapp/estado', [WhatsAppController::class, 'status'])->name('whatsapp.status');
            Route::post('/whatsapp/desconectar', [WhatsAppController::class, 'disconnect'])->name('whatsapp.disconnect');
            Route::post('/whatsapp/teste', [WhatsAppController::class, 'test'])->middleware('throttle:checkout')->name('whatsapp.test');
            Route::put('/whatsapp/avisos', [WhatsAppController::class, 'settings'])->name('whatsapp.settings');
            Route::put('/whatsapp/mensagens/{key}', [WhatsAppController::class, 'updateTemplate'])->name('whatsapp.templates.update');
            Route::delete('/whatsapp/mensagens/{key}', [WhatsAppController::class, 'resetTemplate'])->name('whatsapp.templates.reset');
        });

        // Pacotes de crédito (escopo T8).
        Route::middleware('module:'.Module::Packages->value)->group(function (): void {
            Route::get('/pacotes', [PackageController::class, 'index'])->name('module.packages');
            Route::post('/pacotes', [PackageController::class, 'store'])->name('packages.store');
            Route::put('/pacotes/{package}', [PackageController::class, 'update'])->name('packages.update');
            Route::delete('/pacotes/{package}', [PackageController::class, 'destroy'])->name('packages.destroy');
            Route::post('/pacotes/conceder', [PackageController::class, 'grant'])->name('packages.grant');
        });

        // Planos VIP (escopo T10).
        Route::middleware('module:'.Module::Vip->value)->group(function (): void {
            Route::get('/vip', [VipController::class, 'index'])->name('module.vip');
            Route::post('/vip', [VipController::class, 'store'])->name('vip.store');
            Route::put('/vip/{plan}', [VipController::class, 'update'])->name('vip.update');
            Route::delete('/vip/{plan}', [VipController::class, 'destroy'])->name('vip.destroy');
            Route::post('/vip/conceder', [VipController::class, 'grant'])->name('vip.grant');
            Route::post('/vip/assinaturas/{subscription}/cancelar', [VipController::class, 'cancel'])->name('vip.cancel');
        });

        // Packs +18 (escopo T11).
        Route::middleware('module:'.Module::Vault->value)->group(function (): void {
            Route::get('/packs', [PainelVaultController::class, 'index'])->name('module.vault');
            Route::post('/packs', [PainelVaultController::class, 'store'])->name('vault.store');
            Route::put('/packs/marca-dagua', [PainelVaultController::class, 'settings'])->name('vault.settings');
            Route::get('/packs/{item}', [PainelVaultController::class, 'show'])->whereNumber('item')->name('vault.show');
            Route::put('/packs/{item}', [PainelVaultController::class, 'update'])->whereNumber('item')->name('vault.update');
            Route::delete('/packs/{item}', [PainelVaultController::class, 'destroy'])->whereNumber('item')->name('vault.destroy');
            Route::post('/packs/{item}/midias', [PainelVaultController::class, 'upload'])->name('vault.upload');
            Route::post('/packs/{item}/midias/{media}/mover', [PainelVaultController::class, 'move'])->name('vault.media.move');
            Route::post('/packs/{item}/midias/{media}/capa', [PainelVaultController::class, 'preview'])->name('vault.media.preview');
            Route::delete('/packs/{item}/midias/{media}', [PainelVaultController::class, 'destroyMedia'])->name('vault.media.destroy');
            Route::post('/packs/{item}/acessos', [PainelVaultController::class, 'grant'])->name('vault.grant');
            Route::delete('/packs/{item}/acessos/{customer}', [PainelVaultController::class, 'revoke'])->name('vault.revoke');
        });

        // Vídeo chamada (escopo T12).
        Route::middleware('module:'.Module::Streaming->value)->group(function (): void {
            Route::get('/video', [VideoController::class, 'index'])->name('module.streaming');
            Route::post('/video/pacotes', [VideoController::class, 'store'])->name('video.store');
            Route::put('/video/pacotes/{pack}', [VideoController::class, 'update'])->name('video.update');
            Route::delete('/video/pacotes/{pack}', [VideoController::class, 'destroy'])->name('video.destroy');
            Route::post('/video/conceder', [VideoController::class, 'grant'])->name('video.grant');
        });

        // Site público e domínio próprio (escopo T17 e P8): parte do plano base.
        Route::middleware('module:'.Module::Scheduling->value)->group(function (): void {
            Route::get('/site', [PainelSiteController::class, 'index'])->name('site.index');
            Route::put('/site', [PainelSiteController::class, 'update'])->name('site.update');
            Route::post('/site/midia/{field}', [PainelSiteController::class, 'upload'])
                ->whereIn('field', array_keys(SiteTemplates::MEDIA_FIELDS))
                ->middleware('throttle:uploads')
                ->name('site.media.upload');
            Route::delete('/site/midia/{field}', [PainelSiteController::class, 'removeMedia'])
                ->whereIn('field', array_keys(SiteTemplates::MEDIA_FIELDS))
                ->name('site.media.destroy');

            Route::get('/dominio', [DomainController::class, 'index'])->name('domains.index');
            Route::post('/dominio/disponibilidade', [DomainController::class, 'availability'])->middleware('throttle:checkout')->name('domains.availability');
            Route::post('/dominio/contratar', [DomainController::class, 'buyAddon'])->middleware('throttle:checkout')->name('domains.addon.buy');
            Route::post('/dominio/cancelar-plano', [DomainController::class, 'cancelAddon'])->name('domains.addon.cancel');
            Route::post('/dominio', [DomainController::class, 'store'])->middleware('throttle:checkout')->name('domains.store');
            Route::post('/dominio/{domain}/verificar', [DomainController::class, 'verify'])->whereNumber('domain')->middleware('throttle:checkout')->name('domains.verify');
            Route::post('/dominio/{domain}/principal', [DomainController::class, 'primary'])->whereNumber('domain')->name('domains.primary');
            Route::post('/dominio/plataforma', [DomainController::class, 'usePlatform'])->name('domains.platform');
            Route::delete('/dominio/{domain}', [DomainController::class, 'destroy'])->whereNumber('domain')->name('domains.destroy');
        });

        // Link na bio (escopo T13).
        Route::middleware('module:'.Module::Bio->value)->group(function (): void {
            Route::get('/links', [LinksController::class, 'index'])->name('module.bio');
            Route::put('/links', [LinksController::class, 'update'])->name('links.update');
            Route::post('/links/foto', [LinksController::class, 'photo'])->middleware('throttle:uploads')->name('links.photo');
            Route::post('/links/botoes', [LinksController::class, 'storeButton'])->name('links.buttons.store');
            Route::put('/links/botoes/ordem', [LinksController::class, 'reorder'])->name('links.buttons.reorder');
            Route::put('/links/botoes/{button}', [LinksController::class, 'updateButton'])->name('links.buttons.update');
            Route::delete('/links/botoes/{button}', [LinksController::class, 'destroyButton'])->name('links.buttons.destroy');
            Route::post('/links/zerar', [LinksController::class, 'resetStats'])->name('links.reset');
        });

        // Anúncio no diretório (escopo P9).
        Route::middleware('module:'.Module::Directory->value)->group(function (): void {
            Route::get('/anuncio', [PainelDirectoryController::class, 'index'])->name('module.directory');
            Route::put('/anuncio', [PainelDirectoryController::class, 'update'])->name('directory.update');
            Route::post('/anuncio/capa', [PainelDirectoryController::class, 'cover'])->middleware('throttle:uploads')->name('directory.cover');
            Route::post('/anuncio/fotos', [PainelDirectoryController::class, 'addPhoto'])->middleware('throttle:uploads')->name('directory.photos.store');
            Route::delete('/anuncio/fotos/{index}', [PainelDirectoryController::class, 'removePhoto'])->whereNumber('index')->name('directory.photos.destroy');
            Route::post('/anuncio/videos', [PainelDirectoryController::class, 'addVideo'])->middleware('throttle:uploads')->name('directory.videos.store');
            Route::delete('/anuncio/videos/{index}', [PainelDirectoryController::class, 'removeVideo'])->whereNumber('index')->name('directory.videos.destroy');
            Route::post('/anuncio/disponivel', [PainelDirectoryController::class, 'available'])->name('directory.available');
            Route::post('/anuncio/mapa', [PainelDirectoryController::class, 'map'])->name('directory.map');
            Route::get('/anuncio/desempenho', [PainelDirectoryController::class, 'performance'])->name('directory.performance');
            Route::post('/anuncio/verificacao', [PainelDirectoryController::class, 'verify'])->middleware('throttle:uploads')->name('directory.verify');
            Route::post('/anuncio/destaque', [PainelDirectoryController::class, 'boost'])->middleware('throttle:checkout')->name('directory.boost');
            Route::post('/anuncio/publicar', [PainelDirectoryController::class, 'publish'])->name('directory.publish');
            Route::post('/anuncio/despublicar', [PainelDirectoryController::class, 'unpublish'])->name('directory.unpublish');
        });
    });
