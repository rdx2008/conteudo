<?php

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Support\Tenancy\CurrentTenant;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __invoke(CurrentTenant $current): Response
    {
        $tenant = $current->getOrFail();

        return Inertia::render('Painel/Dashboard', [
            'stats' => [
                'services' => Service::query()->where('is_active', true)->count(),
                'modulesActive' => count($tenant->activeModules()),
                'plan' => $tenant->plan?->name,
            ],
        ]);
    }
}
