<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Domains\CustomDomains;
use App\Enums\DomainType;
use App\Http\Controllers\Controller;
use App\Models\TenantDomain;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Domínio próprio da profissional (escopo P8): cadastro, instruções de
 * DNS, verificação e escolha do endereço principal.
 *
 * TenantDomain não tem o escopo de tenant (é resolvido antes dele), por
 * isso toda consulta aqui filtra pelo tenant atual à mão.
 */
final class DomainController extends Controller
{
    public const MAX_CUSTOM = 3;

    public function __construct(
        private readonly CurrentTenant $current,
        private readonly CustomDomains $domains,
    ) {}

    public function index(): Response
    {
        $tenant = $this->current->getOrFail();
        $tz = $tenant->timezone;

        return Inertia::render('Painel/Domain/Index', [
            'currentUrl' => $tenant->url('/'),
            'domains' => TenantDomain::query()
                ->where('tenant_id', $tenant->id)
                ->orderBy('type')
                ->orderBy('host')
                ->get()
                ->map(fn (TenantDomain $d): array => [
                    'id' => $d->id,
                    'host' => $d->host,
                    'custom' => $d->type === DomainType::Custom,
                    'primary' => $d->is_primary,
                    'verified' => $d->verified_at !== null,
                    'status' => $d->status->getLabel(),
                    'tone' => $d->status->tone(),
                    'txtName' => $this->domains->txtName($d),
                    'txtValue' => $d->verification_token,
                    'lastError' => $d->last_error,
                    'lastChecked' => $d->last_checked_at?->copy()->setTimezone($tz)->format('d/m/Y H:i'),
                    'expiresAt' => $d->expires_at?->copy()->setTimezone($tz)->format('d/m/Y'),
                    'daysLeft' => $d->expires_at !== null ? (int) CarbonImmutable::now()->diffInDays($d->expires_at, false) : null,
                ])
                ->all(),
            'cnameTarget' => config('platform.custom_domains.cname_target'),
            'aRecord' => config('platform.custom_domains.a_record'),
            'maxCustom' => self::MAX_CUSTOM,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:200'],
            'register' => ['boolean'],
        ], [], ['host' => 'domínio']);

        $tenant = $this->current->getOrFail();
        $count = TenantDomain::query()->where('tenant_id', $tenant->id)->where('type', DomainType::Custom)->count();
        if ($count >= self::MAX_CUSTOM) {
            return back()->with('error', sprintf('Limite de %d domínios próprios.', self::MAX_CUSTOM));
        }

        $this->domains->add($tenant, $data['host'], (bool) ($data['register'] ?? false));

        return back()->with('success', ($data['register'] ?? false)
            ? 'Pedido enviado. A agência avisa quando o domínio estiver registrado.'
            : 'Domínio cadastrado. Agora configure o DNS e clique em "Verificar agora".');
    }

    public function verify(int $domain): RedirectResponse
    {
        $record = $this->find($domain);

        return $this->domains->verify($record)
            ? back()->with('success', 'Domínio verificado. O certificado SSL sai em alguns minutos.')
            : back()->with('error', (string) $record->last_error);
    }

    public function primary(int $domain): RedirectResponse
    {
        $this->domains->makePrimary($this->find($domain));

        return back()->with('success', 'Endereço principal atualizado.');
    }

    public function usePlatform(): RedirectResponse
    {
        $this->domains->usePlatformAddress($this->current->getOrFail());

        return back()->with('success', 'O endereço da plataforma voltou a ser o principal.');
    }

    public function destroy(int $domain): RedirectResponse
    {
        $this->domains->remove($this->find($domain));

        return back()->with('success', 'Domínio removido.');
    }

    private function find(int $id): TenantDomain
    {
        return TenantDomain::query()
            ->where('tenant_id', $this->current->getOrFail()->id)
            ->findOrFail($id);
    }
}
