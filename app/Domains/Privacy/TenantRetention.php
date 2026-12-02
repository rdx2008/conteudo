<?php

namespace App\Domains\Privacy;

use App\Domains\Growth\Verifications;
use App\Domains\Monetization\VaultUploads;
use App\Domains\Platform\Audit;
use App\Enums\TenantStatus;
use App\Models\Customer;
use App\Models\DirectoryListing;
use App\Models\LinkPage;
use App\Models\ShortLink;
use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Retenção (escopo LGPD): 90 dias depois do cancelamento, os dados das
 * clientes da profissional são anonimizados e as mídias apagadas.
 * Faturas, pedidos e pagamentos ficam, pelo prazo legal, sem dado pessoal.
 */
final class TenantRetention
{
    public const DAYS = 90;

    public function __construct(
        private readonly CustomerPrivacy $privacy,
        private readonly CurrentTenant $current,
        private readonly Audit $audit,
    ) {}

    /** @return int quantas profissionais foram anonimizadas */
    public function run(): int
    {
        $due = Tenant::query()
            ->where('status', TenantStatus::Canceled)
            ->whereNull('anonymized_at')
            ->where('canceled_at', '<=', CarbonImmutable::now()->subDays(self::DAYS))
            ->get();

        foreach ($due as $tenant) {
            $this->anonymize($tenant);
        }

        return $due->count();
    }

    public function anonymize(Tenant $tenant): void
    {
        $customers = $this->current->run($tenant, function (): int {
            $count = 0;

            Customer::query()->whereNull('anonymized_at')->each(function (Customer $customer) use (&$count): void {
                $this->privacy->erase($customer, 'retenção 90 dias', audit: false);
                $count++;
            });

            return $count;
        });

        // Páginas públicas fora do ar e mídias apagadas.
        ShortLink::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->update(['is_active' => false]);
        LinkPage::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->delete();
        DirectoryListing::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->delete();

        foreach (['sites', 'links', 'anuncios'] as $dir) {
            Storage::disk('public')->deleteDirectory($dir.'/'.$tenant->id);
        }
        Storage::disk(VaultUploads::DISK)->deleteDirectory('vault/'.$tenant->id);
        app(Verifications::class)->purge($tenant->id);

        $tenant->forceFill(['anonymized_at' => CarbonImmutable::now()])->save();

        $this->audit->record('tenant.anonymized', $tenant, after: ['clientes' => $customers], tenant: $tenant, actorLabel: 'sistema');
    }
}
