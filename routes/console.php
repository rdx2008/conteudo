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

Schedule::command('scheduling:maintenance --wallet')
    ->twiceDaily(3, 15)
    ->withoutOverlapping()
    ->onOneServer();
