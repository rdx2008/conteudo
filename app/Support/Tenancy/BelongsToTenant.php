<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Obrigatório em todo model de dados da profissional.
 *
 * - Aplica o TenantScope em todas as consultas.
 * - Preenche tenant_id ao criar, a partir do tenant atual.
 * - Impede mover um registro de um tenant para outro.
 *
 * O teste TenantModelsUseTraitTest falha se algum model com coluna
 * tenant_id não usar este trait.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') === null) {
                $model->setAttribute('tenant_id', app(CurrentTenant::class)->getOrFail()->getKey());
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id') && $model->getOriginal('tenant_id') !== null) {
                throw new LogicException('Um registro não pode mudar de tenant.');
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
