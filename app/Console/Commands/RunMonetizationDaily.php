<?php

namespace App\Console\Commands;

use App\Domains\Messaging\CustomerNotifier;
use App\Domains\Monetization\VipMemberships;
use App\Enums\TenantStatus;
use App\Enums\VipStatus;
use App\Models\Tenant;
use App\Models\VipSubscription;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Rotina diária do VIP (escopo T10): vence as assinaturas e avisa quem
 * vence nos próximos 7 dias (uma vez por assinatura). Os créditos de
 * pacote vencem pela carteira (scheduling:maintenance --wallet).
 */
final class RunMonetizationDaily extends Command
{
    protected $signature = 'monetization:daily';

    protected $description = 'Vence assinaturas VIP e avisa as que vencem em 7 dias';

    public function handle(CurrentTenant $current): int
    {
        $expired = 0;
        $warned = 0;
        $errors = 0;

        Tenant::query()
            ->whereIn('status', [TenantStatus::Active, TenantStatus::Overdue, TenantStatus::Suspended])
            ->orderBy('id')
            ->each(function (Tenant $tenant) use ($current, &$expired, &$warned, &$errors): void {
                try {
                    $current->run($tenant, function () use (&$expired, &$warned): void {
                        $expired += app(VipMemberships::class)->expire();

                        $now = CarbonImmutable::now()->utc();

                        VipSubscription::query()
                            ->with(['customer', 'plan'])
                            ->where('status', VipStatus::Active)
                            ->whereNull('expiring_notified_at')
                            ->where('expires_at', '>', $now)
                            ->where('expires_at', '<=', $now->addDays(7))
                            ->each(function (VipSubscription $sub) use (&$warned, $now): void {
                                // Quem já renovou (outra assinatura ativa depois desta) não recebe.
                                $renewed = VipSubscription::query()
                                    ->where('customer_id', $sub->customer_id)
                                    ->where('status', VipStatus::Active)
                                    ->where('expires_at', '>', $sub->expires_at)
                                    ->exists();

                                $sub->forceFill(['expiring_notified_at' => $now])->save();

                                if (! $renewed) {
                                    app(CustomerNotifier::class)->vipExpiring($sub);
                                    $warned++;
                                }
                            });
                    });
                } catch (Throwable $e) {
                    $errors++;
                    report($e);
                }
            });

        $this->components->info(sprintf('%d VIPs vencidos, %d avisos, %d erros.', $expired, $warned, $errors));

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
