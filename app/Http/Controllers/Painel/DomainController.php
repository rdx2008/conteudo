<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Domains\CustomDomains;
use App\Domains\Platform\AddOns;
use App\Enums\DomainType;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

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
        private readonly AddOns $addons,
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
            'addon' => $this->addonPayload($tenant),
        ]);
    }

    /** "Esse domínio está livre?" (RDAP), sem cadastrar nada. */
    public function availability(Request $request): JsonResponse
    {
        abort_unless($this->addons->domainAllowed($this->current->getOrFail()), 403);

        $data = $request->validate(['host' => ['required', 'string', 'max:200']], [], ['host' => 'domínio']);

        return response()->json($this->domains->availability($data['host']));
    }

    /** Contrata o domínio próprio: gera a fatura proporcional e abre o pagamento. */
    public function buyAddon(): SymfonyResponse
    {
        $invoice = $this->addons->purchaseDomain($this->current->getOrFail());

        return Inertia::location($invoice->payUrl());
    }

    /** Cancela o domínio próprio pago: vale até o fim do período já pago. */
    public function cancelAddon(): RedirectResponse
    {
        $addon = $this->addons->cancelDomain($this->current->getOrFail());

        return back()->with('success', 'Cancelado. O domínio próprio continua funcionando até '.$addon->ends_at?->format('d/m/Y').'.');
    }

    /** @return array<string, mixed> */
    private function addonPayload(Tenant $tenant): array
    {
        $price = $this->addons->domainPriceCents($tenant);
        $active = $this->addons->inForce($tenant);
        $pending = $this->addons->pending($tenant);

        return [
            'offered' => $price !== null,
            'included' => $price === 0,
            'priceCents' => $price,
            'allowed' => $this->addons->domainAllowed($tenant),
            'source' => $active?->source,
            'canceling' => $active?->canceled_at !== null,
            'until' => $active?->ends_at?->timezone($tenant->timezone)->format('d/m/Y'),
            'firstChargeCents' => $price !== null && $price > 0 ? $this->addons->firstPeriod($tenant, $price)['cents'] : null,
            'pendingPayUrl' => $pending?->invoice?->payUrl(),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:200'],
            'register' => ['boolean'],
        ], [], ['host' => 'domínio']);

        $tenant = $this->current->getOrFail();

        if (! $this->addons->domainAllowed($tenant)) {
            return back()->with('error', 'Ative o domínio próprio para cadastrar o seu domínio.');
        }

        $count = TenantDomain::query()->where('tenant_id', $tenant->id)->where('type', DomainType::Custom)->count();
        if ($count >= self::MAX_CUSTOM) {
            return back()->with('error', sprintf('Limite de %d domínios próprios.', self::MAX_CUSTOM));
        }

        // Pedido de registro: não adianta pedir para a agência registrar o que já tem dono.
        if ($data['register'] ?? false) {
            $check = $this->domains->availability($data['host']);

            if ($check['status'] === 'registered') {
                return back()->with('error', $check['message']);
            }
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
