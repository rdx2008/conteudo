<?php

namespace App\Domains\Platform;

use App\Domains\Directory\DirectoryListings;
use App\Domains\Messaging\Evolution\EvolutionClient;
use App\Domains\Messaging\PlatformNotifier;
use App\Domains\Messaging\WhatsAppInstances;
use App\Enums\InvoiceStatus;
use App\Enums\TenantStatus;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\WorkingHour;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

/**
 * Ciclo de vida da profissional (escopo P6 e seção 8.1).
 *
 * pending ─pagou/trial─▶ active ─venceu─▶ overdue ─carência─▶ suspended
 * overdue/suspended ─pagou─▶ active · qualquer um ─cancelou─▶ canceled
 *
 * Os módulos acompanham o status sozinhos: Tenant::activeModules() devolve
 * vazio para suspensa e cancelada, e o site público sai do ar.
 */
final class TenantLifecycle
{
    private const ALLOWED = [
        'pending' => ['active', 'canceled'],
        'active' => ['overdue', 'suspended', 'canceled'],
        'overdue' => ['active', 'suspended', 'canceled'],
        'suspended' => ['active', 'canceled'],
        'canceled' => [],
    ];

    public function __construct(private readonly CurrentTenant $current) {}

    public function activate(Tenant $tenant, string $reason): void
    {
        if ($tenant->status === TenantStatus::Active) {
            return;
        }

        $first = $tenant->activated_at === null;
        $wasBlocked = in_array($tenant->status, [TenantStatus::Overdue, TenantStatus::Suspended], true);

        $this->move($tenant, TenantStatus::Active, $reason, [
            'suspended_at' => null,
            'activated_at' => $tenant->activated_at ?? CarbonImmutable::now(),
        ]);

        if ($first) {
            $this->provision($tenant);
        }

        if ($wasBlocked) {
            DB::afterCommit(fn () => app(PlatformNotifier::class)->reactivated($tenant));
        }
    }

    public function markOverdue(Tenant $tenant, string $reason): void
    {
        if ($tenant->status === TenantStatus::Active) {
            $this->move($tenant, TenantStatus::Overdue, $reason);
        }
    }

    public function suspend(Tenant $tenant, string $reason): void
    {
        if (in_array($tenant->status, [TenantStatus::Active, TenantStatus::Overdue], true)) {
            $this->move($tenant, TenantStatus::Suspended, $reason, ['suspended_at' => CarbonImmutable::now()]);
            DB::afterCommit(fn () => app(PlatformNotifier::class)->suspended($tenant));
        }
    }

    public function cancel(Tenant $tenant, string $reason): void
    {
        if ($tenant->status === TenantStatus::Canceled) {
            return;
        }

        $this->move($tenant, TenantStatus::Canceled, $reason, [
            'canceled_at' => CarbonImmutable::now(),
            'cancel_at_period_end' => false,
        ]);

        PlatformInvoice::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('status', [InvoiceStatus::Open, InvoiceStatus::Overdue])
            ->update(['status' => InvoiceStatus::Canceled]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function move(Tenant $tenant, TenantStatus $to, string $reason, array $extra = []): void
    {
        $from = $tenant->status;

        if (! in_array($to->value, self::ALLOWED[$from->value], true)) {
            throw new LogicException(sprintf('Profissional não pode passar de "%s" para "%s".', $from->label(), $to->label()));
        }

        $tenant->forceFill(['status' => $to, ...$extra])->save();
        $tenant->refreshModuleCache();

        // Anúncio do diretório acompanha o status (escopo P9).
        $listings = app(DirectoryListings::class);
        if (in_array($to, [TenantStatus::Suspended, TenantStatus::Canceled], true)) {
            $listings->autoHide($tenant);
        } elseif ($to === TenantStatus::Active && in_array($from, [TenantStatus::Overdue, TenantStatus::Suspended], true)) {
            $listings->restore($tenant);
        }

        app(Audit::class)->record('tenant.status', $tenant, ['status' => $from->value], ['status' => $to->value, 'motivo' => $reason], $tenant);

        Log::info('tenant.status', [
            'tenant_id' => $tenant->id,
            'from' => $from->value,
            'to' => $to->value,
            'reason' => $reason,
        ]);
    }

    /**
     * Primeira ativação (escopo P7): agenda padrão de segunda a sexta,
     * 9h às 18h, para o site já abrir horários, e a instância de WhatsApp
     * dela na Evolution (ela conecta lendo o QR code no painel).
     */
    private function provision(Tenant $tenant): void
    {
        $this->current->run($tenant, function (): void {
            if (WorkingHour::query()->exists()) {
                return;
            }

            foreach (range(1, 5) as $weekday) {
                WorkingHour::query()->create(['weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '18:00']);
            }
        });

        DB::afterCommit(function () use ($tenant): void {
            if (! app(EvolutionClient::class)->configured()) {
                return;
            }

            try {
                app(WhatsAppInstances::class)->ensure($tenant);
            } catch (Throwable $e) {
                // Sem problema: ela cria ao abrir a tela de WhatsApp.
                report($e);
            }
        });
    }
}
