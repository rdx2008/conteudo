<?php

namespace App\Http\Controllers\Tenant;

use App\Domains\Site\SiteTemplates;
use App\Enums\Module;
use App\Enums\VaultAccessTier;
use App\Http\Controllers\Controller;
use App\Models\DirectoryListing;
use App\Models\Package;
use App\Models\Service;
use App\Models\VaultItem;
use App\Models\VideoPack;
use App\Models\VipPlan;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\View\View;

/**
 * Site público da profissional, desenhado pelo template escolhido
 * (escopo T17). Os textos vêm de tenants.settings['site'], com padrões
 * do template quando a profissional ainda não editou.
 */
final class SiteController extends Controller
{
    public function __invoke(CurrentTenant $current, SiteTemplates $templates): View
    {
        $tenant = $current->getOrFail();
        $tenant->loadMissing('plan');

        $packages = $tenant->hasModule(Module::Packages)
            ? Package::query()->active()->orderBy('price_cents')->get()
            : collect();

        return view($templates->view($tenant), [
            'tenant' => $tenant,
            'site' => $templates->content($tenant),
            'sections' => $templates->sections($tenant),
            'services' => Service::query()->where('is_active', true)->orderBy('name')->get(),
            'packages' => $packages,
            // Galeria: as fotos que ela mesma sobe em "Meu anúncio".
            'gallery' => DirectoryListing::query()->first()?->allPhotoUrls() ?? [],
            'exclusiveStats' => [
                'vault' => $tenant->hasModule(Module::Vault) ? [
                    'count' => VaultItem::query()->published()->count(),
                    'from' => VaultItem::query()->published()->where('access_tier', VaultAccessTier::Purchase)->where('price_cents', '>', 0)->min('price_cents'),
                ] : null,
                'vip' => $tenant->hasModule(Module::Vip) ? VipPlan::query()->active()->orderBy('price_cents')->first(['price_cents', 'period_days']) : null,
                'video' => $tenant->hasModule(Module::Streaming) ? VideoPack::query()->active()->orderBy('price_cents')->first(['price_cents', 'minutes']) : null,
            ],
        ]);
    }
}
