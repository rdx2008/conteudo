<?php

namespace App\Models;

use App\Enums\Module;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cache materializado dos módulos contratados por um tenant.
 *
 * Escrito só pela camada de plataforma (Tenant::syncModules), por isso não
 * usa BelongsToTenant.
 *
 * @property int $tenant_id
 * @property Module $module
 */
class TenantModule extends Model
{
    protected $fillable = ['tenant_id', 'module'];

    protected function casts(): array
    {
        return ['module' => Module::class];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
