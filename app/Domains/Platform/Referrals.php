<?php

namespace App\Domains\Platform;

use App\Enums\InvoiceStatus;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Programa de indicação (Fase 11): cada profissional tem um link. Quem se
 * cadastra por ele ganha desconto na 1ª mensalidade; quem indicou ganha
 * crédito na própria mensalidade quando a indicada paga a primeira fatura.
 * O crédito é abatido da próxima mensalidade.
 */
final class Referrals
{
    /** Sem 0/O e 1/I, fácil de ditar. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function discountCents(): int
    {
        return max(0, (int) config('platform.referral.referred_discount_cents', 0));
    }

    public function rewardCents(): int
    {
        return max(0, (int) config('platform.referral.reward_cents', 0));
    }

    /** Código da profissional, criado na primeira vez que ela pede o link. */
    public function codeFor(Tenant $tenant): string
    {
        if ($tenant->referral_code !== null) {
            return $tenant->referral_code;
        }

        do {
            $code = '';

            for ($i = 0; $i < 8; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Tenant::query()->where('referral_code', $code)->exists());

        $tenant->forceFill(['referral_code' => $code])->save();

        return $code;
    }

    public function link(Tenant $tenant): string
    {
        return route('platform.signup', ['ref' => $this->codeFor($tenant)]);
    }

    /** Profissional ativa dona do código, ou null. */
    public function resolve(?string $code): ?Tenant
    {
        $code = strtoupper(trim((string) $code));

        if ($code === '' || strlen($code) > 12) {
            return null;
        }

        return Tenant::query()->where('referral_code', $code)->whereIn('status', ['active', 'overdue'])->first();
    }

    /**
     * Desconto de boas-vindas: só na 1ª mensalidade da indicada, e nunca
     * maior que o valor que sobra a pagar.
     */
    public function welcomeDiscount(Tenant $tenant, int $payable): int
    {
        if ($tenant->referred_by_tenant_id === null || $this->discountCents() === 0) {
            return 0;
        }

        $hadInvoice = PlatformInvoice::query()->subscription()->where('tenant_id', $tenant->id)->where('status', '!=', InvoiceStatus::Canceled)->exists();

        return $hadInvoice ? 0 : min($this->discountCents(), max(0, $payable));
    }

    /**
     * Usa o crédito de indicação na fatura que está sendo gerada. Chamar
     * dentro da transação da fatura. Devolve quanto foi abatido.
     */
    public function useCredit(Tenant $tenant, int $payable): int
    {
        if ($payable <= 0) {
            return 0;
        }

        $locked = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
        $credit = $locked->platform_credit_cents;
        $use = min($credit, $payable);

        if ($use > 0) {
            $remaining = max(0, $credit - $use);
            $locked->forceFill(['platform_credit_cents' => $remaining])->save();
            $tenant->platform_credit_cents = $remaining;
        }

        return $use;
    }

    /** Fatura cancelada antes de paga: o crédito usada volta para a profissional. */
    public function restoreCredit(PlatformInvoice $invoice): void
    {
        $used = (int) $invoice->credit_used_cents;

        if ($used <= 0) {
            return;
        }

        DB::transaction(function () use ($invoice, $used): void {
            Tenant::query()->whereKey($invoice->tenant_id)->increment('platform_credit_cents', $used);
            $invoice->forceFill(['credit_used_cents' => 0])->save();
        });
    }

    /**
     * A indicada pagou a 1ª fatura real: a indicadora ganha o crédito.
     * Uma vez por indicada, com teto de indicações premiadas por pessoa.
     */
    public function reward(PlatformInvoice $invoice): void
    {
        $tenant = Tenant::query()->whereKey($invoice->tenant_id)->first();

        if ($tenant === null || $tenant->referred_by_tenant_id === null || $tenant->referral_rewarded_at !== null || $invoice->total_cents <= 0 || $this->rewardCents() === 0) {
            return;
        }

        $referrer = Tenant::query()->whereKey($tenant->referred_by_tenant_id)->lockForUpdate()->first();

        if ($referrer === null) {
            return;
        }

        $rewarded = Tenant::query()->where('referred_by_tenant_id', $referrer->id)->whereNotNull('referral_rewarded_at')->count();
        $tenant->forceFill(['referral_rewarded_at' => now()])->save();

        if ($rewarded >= (int) config('platform.referral.max_rewards', 12)) {
            return;
        }

        $referrer->forceFill(['platform_credit_cents' => $referrer->platform_credit_cents + $this->rewardCents()])->save();
        app(Audit::class)->record('referral.rewarded', $referrer, after: ['indicada' => $tenant->name, 'credito' => $this->rewardCents()], tenant: $referrer);
    }

    /** @return array{code: string, link: string, referred: int, paid: int, creditCents: int, discountCents: int, rewardCents: int} */
    public function summary(Tenant $tenant): array
    {
        return [
            'code' => $this->codeFor($tenant),
            'link' => $this->link($tenant),
            'referred' => Tenant::query()->where('referred_by_tenant_id', $tenant->id)->count(),
            'paid' => Tenant::query()->where('referred_by_tenant_id', $tenant->id)->whereNotNull('referral_rewarded_at')->count(),
            'creditCents' => (int) $tenant->platform_credit_cents,
            'discountCents' => $this->discountCents(),
            'rewardCents' => $this->rewardCents(),
        ];
    }
}
