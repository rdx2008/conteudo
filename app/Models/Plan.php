<?php

namespace App\Models;

use App\Enums\Module;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Plano de assinatura que a agência vende às profissionais.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int $monthly_price_cents
 * @property int|null $custom_domain_cents domínio próprio: null não oferecido, 0 incluso, ou centavos por mês
 * @property int $default_billing_day
 * @property string|null $site_template_key
 * @property list<string>|null $module_list
 * @property int $sort_order
 * @property bool $is_active
 */
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'monthly_price_cents',
        'custom_domain_cents',
        'default_billing_day',
        'site_template_key',
        'module_list',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price_cents' => 'integer',
            'default_billing_day' => 'integer',
            'module_list' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Módulos base sempre presentes, valores desconhecidos descartados.
        static::saving(function (Plan $plan): void {
            $plan->module_list = array_map(
                fn (Module $module): string => $module->value,
                Module::sanitize($plan->module_list ?? []),
            );
        });

        // Mudou o que o plano inclui: recalcula os tenants dele.
        static::saved(function (Plan $plan): void {
            if ($plan->wasChanged('module_list')) {
                $plan->tenants()->each(fn (Tenant $tenant) => $tenant->syncModules());
            }
        });
    }

    /** @return HasMany<Tenant, $this> */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    /** @return list<Module> */
    public function modules(): array
    {
        return Module::sanitize($this->module_list ?? []);
    }

    public function monthlyPrice(): float
    {
        return $this->monthly_price_cents / 100;
    }
}
