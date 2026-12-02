<?php

namespace App\Domains\Platform;

use App\Domains\Domains\CustomDomains;
use App\Domains\Domains\TraefikRoutes;
use App\Enums\DomainType;
use App\Enums\InvoiceStatus;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\TenantAddon;
use App\Models\TenantDomain;
use App\Support\Tenancy\TenantResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Domínio próprio como produto. O admin define em cada plano se o domínio
 * é oferecido e por quanto por mês (em branco: não oferecido; 0: incluso).
 * Quem contrata paga o período até o próximo vencimento na hora (valor
 * proporcional) e, depois, o domínio entra como um item da mensalidade.
 * Sem o add-on em vigor, o domínio próprio para de abrir e o endereço da
 * plataforma continua funcionando.
 */
final class AddOns
{
    /** Mês comercial usado no valor proporcional. */
    private const CYCLE_DAYS = 30;

    /**
     * Cache por requisição (a classe é "scoped"): Tenant::url() pergunta
     * isto muitas vezes.
     *
     * @var array<int, bool>
     */
    private array $allowed = [];

    /** Preço mensal no plano da profissional: null (não oferecido), 0 (incluso) ou centavos. */
    public function domainPriceCents(Tenant $tenant): ?int
    {
        $price = Plan::query()->whereKey($tenant->plan_id)->value('custom_domain_cents');

        return $price === null ? null : (int) $price;
    }

    /** Pode usar domínio próprio: incluso no plano ou com add-on em vigor. */
    public function domainAllowed(Tenant $tenant): bool
    {
        return $this->allowed[$tenant->id] ??= $this->domainPriceCents($tenant) === 0
            || $this->inForce($tenant) !== null;
    }

    public function forgetCache(): void
    {
        $this->allowed = [];
    }

    /** Add-on de domínio em vigor (pago ou cortesia). */
    public function inForce(Tenant $tenant): ?TenantAddon
    {
        return TenantAddon::query()
            ->where('tenant_id', $tenant->id)
            ->where('key', TenantAddon::CUSTOM_DOMAIN)
            ->where('status', TenantAddon::ACTIVE)
            ->orderByDesc('id')
            ->get()
            ->first(fn (TenantAddon $a): bool => $a->isInForce());
    }

    /** Pedido aguardando o primeiro pagamento, se houver. */
    public function pending(Tenant $tenant): ?TenantAddon
    {
        return TenantAddon::query()
            ->with('invoice')
            ->where('tenant_id', $tenant->id)
            ->where('key', TenantAddon::CUSTOM_DOMAIN)
            ->where('status', TenantAddon::PENDING)
            ->whereHas('invoice', fn ($q) => $q->where('status', InvoiceStatus::Open->value))
            ->latest('id')
            ->first();
    }

    /**
     * Add-ons pagos que entram na próxima mensalidade (os cancelados saem).
     *
     * @return Collection<int, TenantAddon>
     */
    public function billable(Tenant $tenant): Collection
    {
        return TenantAddon::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', TenantAddon::ACTIVE)
            ->where('source', 'paid')
            ->whereNull('canceled_at')
            ->where('price_cents', '>', 0)
            ->orderBy('id')
            ->get();
    }

    public function monthlyCents(Tenant $tenant): int
    {
        return (int) $this->billable($tenant)->sum('price_cents');
    }

    /**
     * Contrata o domínio próprio: cria o pedido e a fatura do período
     * proporcional. Pedir de novo reaproveita a fatura em aberto.
     */
    public function purchaseDomain(Tenant $tenant): PlatformInvoice
    {
        $price = $this->domainPriceCents($tenant);

        if ($price === null) {
            throw ValidationException::withMessages(['addon' => 'O domínio próprio não está disponível no seu plano.']);
        }

        if ($price === 0 || $this->inForce($tenant) !== null) {
            throw ValidationException::withMessages(['addon' => 'O domínio próprio já está ativo na sua conta.']);
        }

        $pending = $this->pending($tenant);

        if ($pending?->invoice !== null) {
            return $pending->invoice;
        }

        return DB::transaction(function () use ($tenant, $price): PlatformInvoice {
            $today = CarbonImmutable::today((string) config('platform.default_timezone'));
            ['cents' => $cents, 'days' => $days, 'end' => $end] = $this->firstPeriod($tenant, $price);

            $invoice = PlatformInvoice::query()->create([
                'tenant_id' => $tenant->id,
                'kind' => PlatformInvoice::ADDON,
                'period_start' => $today,
                'period_end' => $end,
                'due_date' => $today->addDays(3),
                'subtotal_cents' => $cents,
                'discount_cents' => 0,
                'total_cents' => $cents,
                'status' => InvoiceStatus::Open,
            ]);

            $invoice->items()->create([
                'description' => 'Domínio próprio · '.$today->format('d/m').' a '.$end->format('d/m/Y').($days < self::CYCLE_DAYS ? ' (proporcional)' : ''),
                'amount_cents' => $cents,
            ]);

            TenantAddon::query()->create([
                'tenant_id' => $tenant->id,
                'key' => TenantAddon::CUSTOM_DOMAIN,
                'source' => 'paid',
                'price_cents' => $price,
                'status' => TenantAddon::PENDING,
                'platform_invoice_id' => $invoice->id,
            ]);

            return $invoice;
        });
    }

    /**
     * Primeiro período: da contratação até o próximo vencimento, com o
     * valor proporcional aos dias (mês comercial de 30 dias).
     *
     * @return array{cents: int, days: int, end: CarbonImmutable}
     */
    public function firstPeriod(Tenant $tenant, int $price): array
    {
        $today = CarbonImmutable::today((string) config('platform.default_timezone'));
        $next = $this->nextCharge($tenant);
        $days = $next !== null && $next->gt($today)
            ? max(1, min(self::CYCLE_DAYS, (int) $today->diffInDays($next)))
            : self::CYCLE_DAYS;

        return [
            'cents' => (int) round($price * $days / self::CYCLE_DAYS),
            'days' => $days,
            'end' => $next !== null && $next->gt($today) ? $next : $today->addDays(self::CYCLE_DAYS),
        ];
    }

    /**
     * Próximo vencimento como dia do calendário do negócio (a data é
     * guardada sem hora, e a conta de dias não pode andar com o fuso).
     */
    private function nextCharge(Tenant $tenant): ?CarbonImmutable
    {
        return $tenant->next_charge_date === null
            ? null
            : CarbonImmutable::parse($tenant->next_charge_date->toDateString(), (string) config('platform.default_timezone'))->startOfDay();
    }

    /** Fatura do add-on paga: liga o domínio próprio. Idempotente. */
    public function activate(PlatformInvoice $invoice): void
    {
        $addon = TenantAddon::query()->where('platform_invoice_id', $invoice->id)->lockForUpdate()->first();

        if ($addon === null || $addon->status !== TenantAddon::PENDING) {
            return;
        }

        $addon->forceFill(['status' => TenantAddon::ACTIVE, 'started_at' => now()])->save();
        $this->changed($addon->tenant_id);

        $tenant = Tenant::query()->find($addon->tenant_id);

        if ($tenant !== null) {
            app(Audit::class)->record('addon.activated', $tenant, after: ['servico' => 'domínio próprio', 'mensal' => $addon->price_cents], tenant: $tenant);
        }
    }

    /**
     * A profissional cancela: o domínio vale até o fim do período já pago
     * e deixa de ser cobrado nas próximas mensalidades.
     */
    public function cancelDomain(Tenant $tenant): TenantAddon
    {
        $addon = $this->inForce($tenant);

        if ($addon === null || $addon->source !== 'paid') {
            throw ValidationException::withMessages(['addon' => 'Não há domínio próprio pago para cancelar.']);
        }

        if ($addon->canceled_at !== null) {
            throw ValidationException::withMessages(['addon' => 'O cancelamento já está agendado.']);
        }

        $next = $this->nextCharge($tenant);
        $until = $next !== null && $next->isFuture()
            ? $next
            : CarbonImmutable::now()->addDays(self::CYCLE_DAYS);

        // Em UTC: o banco guarda sem fuso e a tela converte para o do negócio.
        $addon->forceFill(['canceled_at' => now(), 'ends_at' => $until->utc()])->save();
        $this->changed($tenant->id);
        app(Audit::class)->record('addon.canceled', $tenant, after: ['servico' => 'domínio próprio', 'ate' => $until->toDateString()], tenant: $tenant);

        return $addon;
    }

    /** Cortesia da agência: domínio próprio sem cobrança, até ser retirada. */
    public function grantCourtesy(Tenant $tenant): TenantAddon
    {
        $addon = TenantAddon::query()->create([
            'tenant_id' => $tenant->id,
            'key' => TenantAddon::CUSTOM_DOMAIN,
            'source' => 'courtesy',
            'price_cents' => 0,
            'status' => TenantAddon::ACTIVE,
            'started_at' => now(),
        ]);

        $this->changed($tenant->id);
        app(Audit::class)->record('addon.courtesy', $tenant, after: ['servico' => 'domínio próprio'], tenant: $tenant);

        return $addon;
    }

    public function revokeCourtesy(Tenant $tenant): int
    {
        $ended = TenantAddon::query()
            ->where('tenant_id', $tenant->id)
            ->where('key', TenantAddon::CUSTOM_DOMAIN)
            ->where('source', 'courtesy')
            ->where('status', TenantAddon::ACTIVE)
            ->update(['status' => TenantAddon::ENDED, 'ends_at' => now()]);

        $this->changed($tenant->id);

        return $ended;
    }

    /** Há cortesia ativa para a profissional? */
    public function hasCourtesy(Tenant $tenant): bool
    {
        return TenantAddon::query()->where('tenant_id', $tenant->id)->where('key', TenantAddon::CUSTOM_DOMAIN)
            ->where('source', 'courtesy')->where('status', TenantAddon::ACTIVE)->exists();
    }

    /**
     * Rotina diária: encerra add-ons que passaram do fim do período.
     * Devolve quantos terminaram.
     */
    public function expire(): int
    {
        $due = TenantAddon::query()
            ->where('status', TenantAddon::ACTIVE)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->get();

        foreach ($due as $addon) {
            $addon->forceFill(['status' => TenantAddon::ENDED])->save();
            $this->changed($addon->tenant_id);
        }

        return $due->count();
    }

    /**
     * Algo mudou no direito ao domínio: limpa o cache de hosts, tira a
     * profissional do domínio principal que deixou de valer e atualiza o
     * proxy (certificados).
     */
    public function changed(int $tenantId): void
    {
        $this->forgetCache();
        $tenant = Tenant::query()->find($tenantId);

        if ($tenant === null) {
            return;
        }

        $customs = TenantDomain::query()->where('tenant_id', $tenantId)->where('type', DomainType::Custom)->get();

        foreach ($customs as $domain) {
            TenantResolver::forget($domain->host);
        }

        if (! $this->domainAllowed($tenant)) {
            $primaryIsCustom = $customs->contains(fn (TenantDomain $d): bool => $d->is_primary);

            if ($primaryIsCustom) {
                app(CustomDomains::class)->usePlatformAddress($tenant);
            }
        }

        if ($customs->isNotEmpty()) {
            app(TraefikRoutes::class)->sync();
        }
    }
}
