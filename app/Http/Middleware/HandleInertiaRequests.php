<?php

namespace App\Http\Middleware;

use App\Domains\Platform\Impersonation;
use App\Enums\BookingStatus;
use App\Enums\Module;
use App\Models\Booking;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Os valores ligados ao tenant são closures: este middleware roda no
     * grupo "web", antes do IdentifyTenant. As closures só são avaliadas
     * na renderização, quando o tenant já está no contexto.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'auth' => fn (): array => [
                'user' => ($user = $request->user()) instanceof User ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ] : null,
            ],
            'tenant' => function (): ?array {
                $tenant = app(CurrentTenant::class)->get();

                return $tenant === null ? null : [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'status' => $tenant->status->value,
                    'statusLabel' => $tenant->status->label(),
                    'allowsModules' => $tenant->status->allowsModules(),
                    'siteUrl' => $tenant->url('/'),
                    'plan' => $tenant->plan?->name,
                ];
            },
            // Menu do painel: todos os módulos, com o estado de cada um.
            'modules' => function (): array {
                $tenant = app(CurrentTenant::class)->get();

                if ($tenant === null) {
                    return [];
                }

                return array_map(
                    fn (Module $module): array => [
                        'slug' => $module->value,
                        'label' => $module->label(),
                        'icon' => $module->icon(),
                        'active' => $tenant->hasModule($module),
                        'url' => route('painel.module.'.$module->value),
                    ],
                    Module::cases(),
                );
            },
            // Sino do cabeçalho do painel: pedidos esperando resposta.
            'painelAlerts' => function () use ($request): ?array {
                $tenant = app(CurrentTenant::class)->get();

                if ($tenant === null || ! $request->routeIs('painel', 'painel.*') || ! $tenant->hasModule(Module::Scheduling)) {
                    return null;
                }

                return [
                    'awaiting' => Booking::query()
                        ->whereIn('status', [BookingStatus::Pending, BookingStatus::PendingPayment, BookingStatus::ReschedulingPending])
                        ->where('ends_at', '>', now())
                        ->count(),
                ];
            },
            // Aviso fixo quando o super admin está no painel dela.
            'impersonatedBy' => fn (): ?string => $request->hasSession() ? $request->session()->get(Impersonation::SESSION_KEY) : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
