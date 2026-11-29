<?php

namespace App\Providers;

use App\Support\Tenancy\CurrentTenant;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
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

        // Datas como "qua, 02/12" no painel e nos sites.
        Carbon::setLocale((string) config('app.locale'));
        CarbonImmutable::setLocale((string) config('app.locale'));
    }
}
