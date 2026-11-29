<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\View\View;

/**
 * Home da plataforma: apresenta a plataforma às profissionais, com os
 * planos ativos vindos do banco.
 */
final class HomeController extends Controller
{
    public function __invoke(): View
    {
        return view('platform.home', [
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('monthly_price_cents')->get(),
        ]);
    }
}
