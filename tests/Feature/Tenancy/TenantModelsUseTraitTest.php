<?php

use App\Models\AuditLog;
use App\Models\CouponRedemption;
use App\Models\MessageLog;
use App\Models\PlatformInvoice;
use App\Models\ShortLink;
use App\Models\TenantAddon;
use App\Models\TenantDomain;
use App\Models\TenantModule;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/*
| Rede de segurança do isolamento: todo model com coluna tenant_id precisa
| usar BelongsToTenant. As exceções são tabelas escritas só pela camada de
| plataforma e precisam estar listadas aqui, com o motivo.
*/
const PLATFORM_MANAGED_MODELS = [
    TenantDomain::class, // resolvido antes de existir tenant no contexto
    TenantModule::class, // escrito só por Tenant::syncModules()
    PlatformInvoice::class, // fatura da agência; o painel filtra pelo tenant atual
    CouponRedemption::class, // uso de cupom, escrito no cadastro
    MessageLog::class, // também guarda mensagens da agência (tenant nulo); o painel filtra pelo tenant atual
    AuditLog::class, // trilha da plataforma: só o super admin lê
    TenantAddon::class, // add-on de plataforma; o resolvedor de hosts o lê antes de existir tenant
    ShortLink::class, // resolvido pelo encurtador sem tenant; links da agência têm tenant nulo
];

it('exige BelongsToTenant em todo model com tenant_id', function () {
    $offenders = [];
    $checked = 0;

    foreach (glob(app_path('Models/*.php')) as $file) {
        $class = 'App\\Models\\'.basename($file, '.php');

        if (! is_subclass_of($class, Model::class) || in_array($class, PLATFORM_MANAGED_MODELS, true)) {
            continue;
        }

        /** @var Model $model */
        $model = new $class;

        if (! Schema::hasColumn($model->getTable(), 'tenant_id')) {
            continue;
        }

        $checked++;

        if (! in_array(BelongsToTenant::class, class_uses_recursive($class), true)) {
            $offenders[] = $class;
        }
    }

    expect($checked)->toBeGreaterThan(0)
        ->and($offenders)->toBe([], 'Models com tenant_id sem BelongsToTenant: '.implode(', ', $offenders));
});
