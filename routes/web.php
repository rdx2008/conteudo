<?php

use App\Http\Controllers\Admin\VerificationFileController;
use App\Support\Tenancy\HostPattern;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Roteamento por host
|--------------------------------------------------------------------------
|
| Cada host fixo da plataforma tem seu arquivo de rotas. O painel admin
| (Filament) registra as próprias rotas em ADMIN_HOST.
|
| As rotas de profissional aceitam qualquer host que NÃO seja um dos fixos
| (ver HostPattern::tenant). O middleware "tenant" resolve o host na
| tabela tenant_domains e responde 404 se não for de ninguém.
|
*/

Route::domain(config('platform.hosts.platform'))
    ->name('platform.')
    ->group(base_path('routes/platform.php'));

Route::domain(config('platform.hosts.directory'))
    ->middleware(['locale', 'age'])
    ->name('directory.')
    ->group(base_path('routes/directory.php'));

Route::domain(config('platform.hosts.shortener'))
    ->name('shortener.')
    ->group(base_path('routes/shortener.php'));

Route::domain('{'.HostPattern::PARAMETER.'}')
    ->where([HostPattern::PARAMETER => HostPattern::tenant()])
    ->middleware('tenant')
    ->group(base_path('routes/tenant.php'));

// Documentos de verificação: só o super admin, por link assinado de poucos minutos.
Route::domain(config('platform.hosts.admin'))
    ->middleware('signed')
    ->get('/verificacoes/{verification}/{kind}', VerificationFileController::class)
    ->whereNumber('verification')
    ->where('kind', 'documento|selfie')
    ->name('admin.verification.file');
