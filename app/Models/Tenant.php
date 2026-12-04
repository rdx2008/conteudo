<?php

namespace App\Models;

use App\Domains\Platform\AddOns;
use App\Enums\DomainType;
use App\Enums\Module;
use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Support\Tenancy\TenantScope;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Uma profissional (cliente da agência). Substitui a linha de mbpp_tenants
 * e o subsite do Multisite.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property TenantStatus $status
 * @property int|null $plan_id
 * @property int|null $owner_user_id
 * @property string $timezone
 * @property array<string, mixed>|null $settings
 * @property string|null $document CPF ou CNPJ, só dígitos
 * @property string|null $whatsapp
 * @property int|null $billing_day
 * @property Carbon|null $next_charge_date
 * @property bool $cancel_at_period_end
 * @property string|null $asaas_customer_id
 * @property Carbon|null $activated_at
 * @property Carbon|null $suspended_at
 * @property Carbon|null $canceled_at
 * @property Carbon|null $anonymized_at
 * @property string|null $calendar_token link secreto da agenda no celular (.ics)
 * @property-read Plan|null $plan
 * @property-read User|null $owner
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'status',
        'plan_id',
        'owner_user_id',
        'timezone',
        'settings',
        'suspended_at',
        'canceled_at',
        'document',
        'whatsapp',
        'billing_day',
        'next_charge_date',
        'cancel_at_period_end',
        'activated_at',
    ];

    /** @var list<Module>|null */
    private ?array $moduleCache = null;

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'settings' => 'array',
            'suspended_at' => 'datetime',
            'canceled_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'billing_day' => 'integer',
            'next_charge_date' => 'date',
            'cancel_at_period_end' => 'boolean',
            'activated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /**
     * Conta Asaas dela. Sem o escopo de tenant: lida pelo admin da agência,
     * fora do contexto de uma profissional (só exibe o estado, nunca a chave).
     *
     * @return HasOne<TenantPaymentSettings, $this>
     */
    public function paymentSettings(): HasOne
    {
        return $this->hasOne(TenantPaymentSettings::class)->withoutGlobalScope(TenantScope::class);
    }

    /** @return HasMany<PlatformInvoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(PlatformInvoice::class);
    }

    /** @return HasMany<TenantDomain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(TenantDomain::class);
    }

    /** @return HasOne<TenantDomain, $this> */
    public function primaryDomain(): HasOne
    {
        return $this->hasOne(TenantDomain::class)
            ->whereNotNull('verified_at')
            ->orderByDesc('is_primary')
            ->orderByRaw('case when type = ? then 0 else 1 end', [DomainType::Custom->value]);
    }

    /** @return HasMany<TenantModule, $this> */
    public function moduleRows(): HasMany
    {
        return $this->hasMany(TenantModule::class);
    }

    /**
     * Módulos contratados (plano + add-ons), independentemente do status.
     *
     * @return list<Module>
     */
    public function contractedModules(): array
    {
        if ($this->moduleCache === null) {
            $this->moduleCache = Module::sanitize(
                $this->moduleRows()->pluck('module')->all()
            );
        }

        return $this->moduleCache;
    }

    /**
     * Módulos que a profissional pode usar agora. Suspensa ou cancelada,
     * não tem nenhum.
     *
     * @return list<Module>
     */
    public function activeModules(): array
    {
        return $this->status->allowsModules() ? $this->contractedModules() : [];
    }

    public function hasModule(Module $module): bool
    {
        return in_array($module, $this->activeModules(), true);
    }

    /**
     * Regrava os módulos contratados a partir do plano.
     * Add-ons avulsos entram aqui na Fase 3.
     */
    public function syncModules(): void
    {
        $modules = Module::sanitize($this->plan?->modules() ?? []);

        $this->moduleRows()->delete();

        foreach ($modules as $module) {
            $this->moduleRows()->create(['module' => $module]);
        }

        $this->moduleCache = null;
    }

    public function isMember(User $user): bool
    {
        return $this->members()->whereKey($user->getKey())->exists();
    }

    public function roleOf(User $user): ?TenantRole
    {
        $member = $this->members()->whereKey($user->getKey())->first();

        if ($member === null) {
            return null;
        }

        /** @var object{role: string} $pivot */
        $pivot = $member->getRelation('pivot');

        return TenantRole::tryFrom($pivot->role);
    }

    /** URL absoluta no domínio principal da profissional. */
    public function url(string $path = '/'): string
    {
        $domain = $this->primaryDomain()->first();

        // Domínio próprio sem add-on em vigor: links saem no endereço da plataforma.
        if ($domain !== null && $domain->type === DomainType::Custom && ! app(AddOns::class)->domainAllowed($this)) {
            $domain = null;
        }

        $host = $domain !== null ? $domain->host : $this->slug.'.'.config('platform.domain');

        $scheme = app()->isProduction() ? 'https' : request()->getScheme();

        // Em desenvolvimento o APP_URL tem porta (ex.: :8000); em produção, não.
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);
        $host .= is_int($port) && ! in_array($port, [80, 443], true) ? ':'.$port : '';

        return $scheme.'://'.$host.'/'.ltrim($path, '/');
    }

    public function refreshModuleCache(): void
    {
        $this->moduleCache = null;
    }
}
