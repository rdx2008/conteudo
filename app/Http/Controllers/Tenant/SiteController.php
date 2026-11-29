<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\View\View;

/**
 * Site público da profissional. Na Fase 7 vira o site de seções
 * configuráveis. Por enquanto mostra nome e serviços ativos.
 */
final class SiteController extends Controller
{
    public function __invoke(CurrentTenant $current): View
    {
        return view('tenant.site', [
            'tenant' => $current->getOrFail(),
            'services' => Service::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }
}
