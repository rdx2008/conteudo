<?php

namespace App\Models;

use App\Enums\DomainType;
use App\Support\Tenancy\HostPattern;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Host que leva ao site de uma profissional.
 *
 * Gerenciado pela plataforma, por isso não usa BelongsToTenant: a resolução
 * de host acontece antes de existir um tenant no contexto.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $host
 * @property DomainType $type
 * @property bool $is_primary
 * @property string|null $verification_token
 * @property Carbon|null $verified_at
 */
class TenantDomain extends Model
{
    protected $fillable = [
        'tenant_id',
        'host',
        'type',
        'is_primary',
        'verification_token',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => DomainType::class,
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (TenantDomain $domain): void {
            $domain->host = HostPattern::normalize($domain->host);
        });

        static::saved(function (TenantDomain $domain): void {
            TenantResolver::forget($domain->host);

            if ($domain->wasChanged('host')) {
                TenantResolver::forget((string) $domain->getOriginal('host'));
            }
        });

        static::deleted(function (TenantDomain $domain): void {
            TenantResolver::forget($domain->host);
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }
}
