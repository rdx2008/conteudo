<?php

namespace App\Providers;

use App\Domains\Messaging\Evolution\EvolutionClient;
use App\Domains\Monetization\CustomerAuth;
use App\Domains\Platform\AddOns;
use App\Domains\Video\Jitsi;
use App\Jobs\SendWhatsAppMessage;
use App\Models\Booking;
use App\Models\Campaign;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DirectoryListing;
use App\Models\Order;
use App\Models\Package;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\User;
use App\Models\VaultItem;
use App\Models\VideoPack;
use App\Models\VipPlan;
use App\Models\WaitlistEntry;
use App\Support\Tenancy\CurrentTenant;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // scoped: descartado ao fim de cada request e entre jobs da fila.
        $this->app->scoped(CurrentTenant::class);
        $this->app->scoped(CustomerAuth::class);
        $this->app->scoped(AddOns::class);

        $this->app->singleton(EvolutionClient::class, fn (): EvolutionClient => EvolutionClient::fromConfig());
        $this->app->singleton(Jitsi::class, fn (): Jitsi => Jitsi::fromConfig());
    }

    public function boot(): void
    {
        // Pega acesso a relação não carregada e atributo inexistente em dev e testes.
        Model::shouldBeStrict(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        RateLimiter::for('login', function (Request $request): Limit {
            $key = strtolower((string) $request->input('email')).'|'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        // Agendamento público: freia robôs sem atrapalhar quem agenda.
        RateLimiter::for('public-booking', function (Request $request): array {
            return [
                Limit::perMinute(6)->by('pb|'.$request->ip()),
                Limit::perHour(30)->by('pbh|'.$request->ip()),
            ];
        });

        RateLimiter::for('webhooks', fn (Request $request): Limit => Limit::perMinute(240)->by('wh|'.$request->ip()));

        // Link mágico do cliente: por IP e por e-mail.
        RateLimiter::for('customer-login', fn (Request $request): array => [
            Limit::perMinute(5)->by('cl|'.$request->ip()),
            Limit::perHour(5)->by('cle|'.strtolower((string) $request->input('email'))),
        ]);

        RateLimiter::for('checkout', fn (Request $request): Limit => Limit::perMinute(10)->by('co|'.$request->ip()));

        // Encurtador e "agendar" do diretório: freiam robôs inflando cliques.
        RateLimiter::for('shortener', fn (Request $request): Limit => Limit::perMinute(60)->by('sl|'.$request->ip()));

        // Upload de fotos e vídeo do site, da bio e do anúncio.
        RateLimiter::for('uploads', fn (Request $request): Limit => Limit::perMinute(20)->by('up|'.$request->user()?->id.'|'.$request->ip()));

        // Tipos polimórficos gravados como apelido, não como nome de classe:
        // renomear um model não quebra os dados.
        RateLimiter::for('signup', function (Request $request): array {
            return [
                Limit::perHour(5)->by('su|'.$request->ip()),
                Limit::perDay(3)->by('sue|'.strtolower((string) $request->input('email'))),
            ];
        });

        // WhatsApp: limite por instância, para o número não ser bloqueado.
        RateLimiter::for('whatsapp', fn (SendWhatsAppMessage $job): Limit => Limit::perMinute(max(1, (int) config('services.evolution.per_minute', 20)))->by('wa|'.$job->instance));

        Relation::enforceMorphMap([
            'booking' => Booking::class,
            'order' => Order::class,
            'platform_invoice' => PlatformInvoice::class,
            'package' => Package::class,
            'vip_plan' => VipPlan::class,
            'vault_item' => VaultItem::class,
            'video_pack' => VideoPack::class,
            // Entidades citadas na auditoria.
            'tenant' => Tenant::class,
            'customer' => Customer::class,
            'user' => User::class,
            'directory_listing' => DirectoryListing::class,
            'tenant_domain' => TenantDomain::class,
            'coupon' => Coupon::class,
            'campaign' => Campaign::class,
            'waitlist_entry' => WaitlistEntry::class,
        ]);

        // Datas como "qua, 02/12" no painel e nos sites.
        Carbon::setLocale((string) config('app.locale'));
        CarbonImmutable::setLocale((string) config('app.locale'));
    }
}
