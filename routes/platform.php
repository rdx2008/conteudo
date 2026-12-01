<?php

use App\Http\Controllers\Platform\HealthController;
use App\Http\Controllers\Platform\HomeController;
use App\Http\Controllers\Platform\InvoicePaymentController;
use App\Http\Controllers\Platform\SignupController;
use App\Http\Controllers\Webhooks\AsaasPlatformWebhookController;
use App\Http\Controllers\Webhooks\AsaasTenantWebhookController;
use Illuminate\Support\Facades\Route;

// Site da plataforma (agência).
Route::get('/', HomeController::class)->name('home');

// Cadastro da profissional (escopo P1).
Route::get('/seja-profissional', [SignupController::class, 'show'])->name('signup');
Route::post('/seja-profissional', [SignupController::class, 'store'])
    ->middleware('throttle:signup')
    ->name('signup.store');

// Fatura da mensalidade, sem login (escopo P4).
Route::get('/pagamento/{token}', [InvoicePaymentController::class, 'show'])->name('invoice.show');
Route::post('/pagamento/{token}', [InvoicePaymentController::class, 'pay'])
    ->middleware('throttle:checkout')
    ->name('invoice.pay');
Route::get('/pagamento/{token}/status', [InvoicePaymentController::class, 'status'])->name('invoice.status');

/*
| Webhooks: sem sessão de usuário nem CSRF (exceção em bootstrap/app.php).
| Cada um valida o próprio token.
*/
Route::post('/webhooks/asaas/platform', AsaasPlatformWebhookController::class)
    ->middleware('throttle:webhooks')
    ->name('webhooks.asaas.platform');

Route::post('/webhooks/asaas/tenant/{tenant}', AsaasTenantWebhookController::class)
    ->whereNumber('tenant')
    ->middleware('throttle:webhooks')
    ->name('webhooks.asaas.tenant');

// Monitor externo (Fase 9): exige OPS_HEALTH_TOKEN no Authorization.
Route::get('/ops/saude', HealthController::class)
    ->middleware('throttle:webhooks')
    ->name('ops.health');
