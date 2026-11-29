<?php

namespace App\Http\Controllers\Tenant;

use App\Domains\Site\SiteTemplates;
use App\Enums\Module;
use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Models\Service;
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
        ]);
    }
}
