<?php

use App\Http\Controllers\Webhooks\AsaasTenantWebhookController;
use Illuminate\Support\Facades\Route;

// Site da plataforma (agência). Cadastro, pagamento e /minha-conta entram na Fase 3.

Route::view('/', 'platform.home')->name('home');

/*
| Webhooks: sem sessão de usuário nem CSRF (exceção em bootstrap/app.php).
| Cada um valida o próprio token.
*/
Route::post('/webhooks/asaas/tenant/{tenant}', AsaasTenantWebhookController::class)
    ->whereNumber('tenant')
    ->middleware('throttle:webhooks')
    ->name('webhooks.asaas.tenant');
