<?php

namespace App\Http\Controllers\Painel;

use App\Enums\Module;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página provisória de cada módulo, até a fase que o implementa.
 * O bloqueio por assinatura já vale (middleware module:{slug}).
 */
final class ModulePageController extends Controller
{
    private const PHASE = [
        'scheduling' => 1,
        'packages' => 5,
        'vip' => 5,
        'vault' => 5,
        'streaming' => 6,
        'bio' => 7,
        'directory' => 7,
    ];

    public function __invoke(Request $request): Response
    {
        $module = Module::from((string) $request->route()?->defaults['module']);

        return Inertia::render('Painel/ModulePlaceholder', [
            'module' => [
                'slug' => $module->value,
                'label' => $module->label(),
                'description' => $module->description(),
                'icon' => $module->icon(),
                'phase' => self::PHASE[$module->value],
            ],
        ]);
    }
}
