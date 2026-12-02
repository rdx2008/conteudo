<?php

namespace App\Domains\Growth;

use App\Domains\Platform\Audit;
use App\Enums\InvoiceStatus;
use App\Enums\ListingStatus;
use App\Models\BoostPlan;
use App\Models\DirectoryListing;
use App\Models\ListingBoost;
use App\Models\PlatformInvoice;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Destaque pago no diretório: a profissional contrata um plano, paga a
 * fatura (Pix ou cartão, mesma página da mensalidade) e o anúncio sobe
 * na lista e nos destaques do topo pelos dias contratados. Destaques
 * seguidos se somam; a agência também pode dar cortesia.
 */
final class Boosts
{
    /** Dias que a fatura do destaque fica aberta para pagamento. */
    public const INVOICE_DAYS = 3;

    /** @return Collection<int, BoostPlan> */
    public function plans(): Collection
    {
        return BoostPlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('price_cents')->get();
    }

    /**
     * Cria o destaque aguardando pagamento e a fatura dele. Pedir de novo
     * o mesmo plano reaproveita a fatura que ainda está aberta.
     */
    public function purchase(DirectoryListing $listing, BoostPlan $plan): PlatformInvoice
    {
        if ($listing->status !== ListingStatus::Published || $listing->auto_hidden) {
            throw ValidationException::withMessages(['boost' => 'Publique o anúncio no diretório antes de contratar destaque.']);
        }

        if (! $plan->is_active) {
            throw ValidationException::withMessages(['boost' => 'Este plano de destaque não está mais disponível.']);
        }

        $pending = ListingBoost::query()->withoutGlobalScope(TenantScope::class)
            ->where('directory_listing_id', $listing->id)
            ->where('boost_plan_id', $plan->id)
            ->where('status', ListingBoost::PENDING)
            ->whereHas('invoice', fn ($q) => $q->where('status', InvoiceStatus::Open))
            ->with('invoice')
            ->latest('id')
            ->first();

        if ($pending?->invoice !== null) {
            return $pending->invoice;
        }

        return DB::transaction(function () use ($listing, $plan): PlatformInvoice {
            $today = CarbonImmutable::today((string) config('platform.default_timezone'));

            $invoice = PlatformInvoice::query()->create([
                'tenant_id' => $listing->tenant_id,
                'kind' => PlatformInvoice::BOOST,
                'period_start' => $today,
                'period_end' => $today->addDays($plan->days),
                'due_date' => $today->addDays(self::INVOICE_DAYS),
                'subtotal_cents' => $plan->price_cents,
                'discount_cents' => 0,
                'total_cents' => $plan->price_cents,
                'status' => InvoiceStatus::Open,
            ]);

            $invoice->items()->create([
                'description' => $plan->name.' no diretório · '.$plan->days.' dias',
                'amount_cents' => $plan->price_cents,
            ]);

            $boost = new ListingBoost([
                'directory_listing_id' => $listing->id,
                'boost_plan_id' => $plan->id,
                'platform_invoice_id' => $invoice->id,
                'days' => $plan->days,
                'price_cents' => $plan->price_cents,
                'status' => ListingBoost::PENDING,
                'source' => 'paid',
            ]);
            $boost->tenant_id = $listing->tenant_id;
            $boost->save();

            return $invoice;
        });
    }

    /** Fatura de destaque paga: liga o destaque. Idempotente. */
    public function activate(PlatformInvoice $invoice): void
    {
        $boost = ListingBoost::query()->withoutGlobalScope(TenantScope::class)
            ->where('platform_invoice_id', $invoice->id)
            ->lockForUpdate()
            ->first();

        if ($boost === null || $boost->status !== ListingBoost::PENDING) {
            return;
        }

        $this->start($boost);
        $listing = DirectoryListing::query()->withoutGlobalScope(TenantScope::class)->find($boost->directory_listing_id);

        if ($listing !== null) {
            app(Audit::class)->record('boost.activated', $listing, after: ['dias' => $boost->days, 'ate' => $boost->ends_at?->toDateTimeString()], tenant: null);
        }
    }

    /** Cortesia da agência: destaque sem cobrança. */
    public function grantCourtesy(DirectoryListing $listing, int $days): ListingBoost
    {
        if ($days < 1 || $days > 365) {
            throw ValidationException::withMessages(['days' => 'Informe de 1 a 365 dias.']);
        }

        $boost = new ListingBoost([
            'directory_listing_id' => $listing->id,
            'days' => $days,
            'price_cents' => 0,
            'status' => ListingBoost::PENDING,
            'source' => 'courtesy',
        ]);
        $boost->tenant_id = $listing->tenant_id;
        $boost->save();

        $this->start($boost);
        app(Audit::class)->record('boost.courtesy', $listing, after: ['dias' => $days]);

        return $boost;
    }

    /**
     * Encerra os vencidos e recalcula o fim do destaque dos anúncios.
     * Roda todo dia; a ordenação já ignora destaque vencido, então um
     * atraso aqui não deixa ninguém em destaque além do prazo.
     */
    public function expire(): int
    {
        $expired = ListingBoost::query()->withoutGlobalScope(TenantScope::class)
            ->where('status', ListingBoost::ACTIVE)
            ->where('ends_at', '<=', now())
            ->get();

        foreach ($expired as $boost) {
            $boost->forceFill(['status' => ListingBoost::EXPIRED])->save();
            $this->syncListing($boost->directory_listing_id);
        }

        return $expired->count();
    }

    /** Liga o destaque depois do que já estiver em vigor (soma, não sobrepõe). */
    private function start(ListingBoost $boost): void
    {
        $listing = DirectoryListing::query()->withoutGlobalScope(TenantScope::class)->whereKey($boost->directory_listing_id)->lockForUpdate()->firstOrFail();
        $now = CarbonImmutable::now();
        $start = $listing->boosted_until !== null && $listing->boosted_until->isFuture()
            ? CarbonImmutable::instance($listing->boosted_until)
            : $now;

        $boost->forceFill([
            'status' => ListingBoost::ACTIVE,
            'starts_at' => $start,
            'ends_at' => $start->addDays($boost->days),
        ])->save();

        $this->syncListing($listing->id);
    }

    private function syncListing(int $listingId): void
    {
        $until = ListingBoost::query()->withoutGlobalScope(TenantScope::class)
            ->where('directory_listing_id', $listingId)
            ->where('status', ListingBoost::ACTIVE)
            ->max('ends_at');

        DirectoryListing::query()->withoutGlobalScope(TenantScope::class)
            ->whereKey($listingId)
            ->update(['boosted_until' => $until]);
    }
}
