<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Serviço extra contratado pela profissional (hoje: domínio próprio).
 * Escrito só pela camada de plataforma, por isso sem o escopo de tenant:
 * o resolvedor de hosts o consulta antes de existir tenant no contexto.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $key
 * @property string $source paid | courtesy
 * @property int $price_cents
 * @property string $status pending | active | ended
 * @property int|null $platform_invoice_id
 * @property Carbon|null $started_at
 * @property Carbon|null $canceled_at
 * @property Carbon|null $ends_at
 */
class TenantAddon extends Model
{
    public const CUSTOM_DOMAIN = 'custom_domain';

    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const ENDED = 'ended';

    protected $fillable = ['tenant_id', 'key', 'source', 'price_cents', 'status', 'platform_invoice_id', 'started_at', 'canceled_at', 'ends_at'];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'started_at' => 'datetime',
            'canceled_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<PlatformInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PlatformInvoice::class, 'platform_invoice_id');
    }

    /** Vale agora: ativo e ainda dentro do período pago. */
    public function isInForce(): bool
    {
        return $this->status === self::ACTIVE && ($this->ends_at === null || $this->ends_at->isFuture());
    }
}
