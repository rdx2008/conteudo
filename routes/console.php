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

// Comunicação (escopo T15): lembretes com confirmação e resumo mensal.
Schedule::command('messaging:reminders')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('messaging:monthly-report')
    ->monthlyOn(1, '09:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->onOneServer();

// Monetização (escopo T10): VIP vencido e aviso de 7 dias.
Schedule::command('monetization:daily')
    ->dailyAt('08:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->onOneServer();

// Vídeo chamada (escopo T12): lobby, duração e abandono.
Schedule::command('video:tick')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

// Domínios próprios (escopo P8): verificação de DNS e vencimento (RDAP).
Schedule::command('domains:daily')
    ->dailyAt('04:30')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->onOneServer();

// LGPD: anonimiza profissionais canceladas há mais de 90 dias.
Schedule::command('privacy:retention')
    ->dailyAt('05:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->onOneServer();
