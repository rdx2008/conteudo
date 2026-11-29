<?php

use Illuminate\Support\Facades\Schedule;

/*
| Rotinas agendadas (escopo, seção 10). O container "scheduler" roda
| `php artisan schedule:work`; não depende de visitas ao site.
*/

Schedule::command('scheduling:maintenance')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Mensalidade da plataforma (escopo P4).
Schedule::command('platform:billing-cycle')
    ->dailyAt('03:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('scheduling:maintenance --wallet')
    ->twiceDaily(3, 15)
    ->withoutOverlapping()
    ->onOneServer();
