<?php

namespace App\Models;

use App\Enums\DomainStatus;
use App\Enums\DomainType;
use App\Support\Tenancy\HostPattern;
use App\Support\Tenancy\TenantResolver;
use Carbon\CarbonInterface;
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
 * @property DomainStatus $status
 * @property bool $is_primary
 * @property string|null $verification_token
 * @property Carbon|null $verified_at
 * @property CarbonInterface|null $registered_at
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $reminder_sent_at
 * @property CarbonInterface|null $last_checked_at
 * @property string|null $last_error
 */
class TenantDomain extends Model
{
    protected $fillable = [
        'tenant_id',
        'host',
        'type',
        'status',
        'is_primary',
        'verification_token',
        'verified_at',
        'registered_at',
        'expires_at',
        'reminder_sent_at',
        'last_checked_at',
        'last_error',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'active',
        'is_primary' => false,
    ];

    protected function casts(): array
    {
        return [
            'type' => DomainType::class,
            'status' => DomainStatus::class,
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
            'registered_at' => 'datetime',
            'expires_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'last_checked_at' => 'datetime',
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
