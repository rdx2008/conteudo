<?php

namespace App\Domains\Platform\Actions;

use App\Domains\Platform\Billing\PlatformBilling;
use App\Domains\Platform\Referrals;
use App\Domains\Platform\TenantLifecycle;
use App\Enums\CouponType;
use App\Enums\TenantStatus;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Cpf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cadastro público da profissional (escopo P1).
 *
 * Cria a conta de acesso, a profissional em "pendente" e a 1ª fatura,
 * que vence hoje. Cupom trial ativa direto e adia a 1ª cobrança.
 */
final class RegisterTenant
{
    public function __construct(
        private readonly CreateTenant $createTenant,
        private readonly PlatformBilling $billing,
        private readonly TenantLifecycle $lifecycle,
    ) {}

    /**
     * @param  array{business_name: string, owner_name: string, email: string, password: string, whatsapp: string, document: string, slug: string, plan_id: int, coupon?: string|null, ref?: string|null}  $data
     * @return array{tenant: Tenant, invoice: PlatformInvoice|null}
     */
    public function __invoke(array $data): array
    {
        $plan = Plan::query()->where('is_active', true)->findOrFail($data['plan_id']);
        $today = CarbonImmutable::today((string) config('platform.default_timezone'));

        return DB::transaction(function () use ($data, $plan, $today): array {
            $coupon = $this->reserveCoupon($data['coupon'] ?? null, $today, $data['email']);

            $owner = User::query()->create([
                'name' => $data['owner_name'],
                'email' => mb_strtolower(trim($data['email'])),
                'password' => $data['password'],
                'phone' => Cpf::digits($data['whatsapp']),
            ]);

            $tenant = ($this->createTenant)(
                name: $data['business_name'],
                owner: $owner,
                plan: $plan,
                slug: $data['slug'],
                status: TenantStatus::Pending,
            );

            $trial = $coupon?->type === CouponType::Trial;
            // Dia de cobrança até 28, para existir em todos os meses.
            $firstDue = $trial ? $today->addDays($coupon->value) : $today;

            $referrer = $this->referrer($data['ref'] ?? null, $data['email'], $data['document']);

            $tenant->forceFill([
                'referred_by_tenant_id' => $referrer?->id,
                'document' => Cpf::digits($data['document']),
                'whatsapp' => Cpf::digits($data['whatsapp']),
                'billing_day' => min(28, $firstDue->day),
                'next_charge_date' => $firstDue,
            ])->save();

            $invoice = null;

            if ($trial) {
                $this->lifecycle->activate($tenant, 'Cupom trial '.$coupon->code);
            } else {
                $invoice = $this->billing->invoiceFor($tenant, $firstDue, $coupon);
            }

            if ($coupon !== null) {
                CouponRedemption::query()->create([
                    'coupon_id' => $coupon->id,
                    'tenant_id' => $tenant->id,
                    'platform_invoice_id' => $invoice?->id,
                ]);
            }

            return ['tenant' => $tenant->refresh(), 'invoice' => $invoice];
        });
    }

    /**
     * Quem indicou, se o código vale. A profissional não pode indicar a si
     * mesma (mesmo e-mail ou documento).
     */
    private function referrer(?string $code, string $email, string $document): ?Tenant
    {
        $referrer = app(Referrals::class)->resolve($code);

        if ($referrer === null) {
            return null;
        }

        $sameDocument = $referrer->document !== null && $referrer->document === Cpf::digits($document);
        $sameEmail = $referrer->loadMissing('owner')->owner?->email === mb_strtolower(trim($email));

        return $sameDocument || $sameEmail ? null : $referrer;
    }

    /**
     * Valida o cupom e reserva um uso com UPDATE condicional: dois
     * cadastros simultâneos não passam do limite.
     */
    private function reserveCoupon(?string $code, CarbonImmutable $today, string $email): ?Coupon
    {
        $code = $code !== null ? mb_strtoupper(trim($code)) : '';

        if ($code === '') {
            return null;
        }

        $coupon = self::findUsable($code, $today, $email);

        $reserved = Coupon::query()
            ->whereKey($coupon->id)
            ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'))
            ->increment('used_count');

        if ($reserved === 0) {
            throw ValidationException::withMessages(['coupon' => 'Este cupom esgotou.']);
        }

        return $coupon;
    }

    /**
     * Cupom válido hoje, ou erro de validação com o motivo. Sem e-mail
     * (prévia na tela de cadastro), a restrição por e-mail não é conferida.
     */
    public static function findUsable(string $code, CarbonImmutable $today, ?string $email = null): Coupon
    {
        $coupon = Coupon::query()->where('code', mb_strtoupper(trim($code)))->first();

        if ($coupon === null || ! $coupon->is_active) {
            throw ValidationException::withMessages(['coupon' => 'Cupom não encontrado.']);
        }

        if ($coupon->valid_until !== null && $coupon->valid_until->lt($today)) {
            throw ValidationException::withMessages(['coupon' => 'Este cupom expirou.']);
        }

        if ($email !== null && $coupon->restricted_email !== null && $coupon->restricted_email !== mb_strtolower(trim($email))) {
            throw ValidationException::withMessages(['coupon' => 'Este cupom é exclusivo de outro cadastro. Use o e-mail para o qual ele foi enviado.']);
        }

        if ($coupon->max_uses !== null && $coupon->used_count >= $coupon->max_uses) {
            throw ValidationException::withMessages(['coupon' => 'Este cupom esgotou.']);
        }

        return $coupon;
    }
}
