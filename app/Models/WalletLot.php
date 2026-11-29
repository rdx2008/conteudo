<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Lote de crédito com validade. O saldo do lote é a soma dos lançamentos
 * dele; o campo minutes guarda só o valor de entrada, para histórico.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property string $kind
 * @property int $minutes
 * @property string $source_type
 * @property int|null $source_id
 * @property list<int>|null $service_ids null = vale para qualquer serviço
 * @property Carbon|null $expires_at
 * @property int|null $remaining_minutes Preenchido por withSum nas consultas da carteira.
 */
class WalletLot extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'kind', 'minutes', 'source_type', 'source_id', 'service_ids', 'expires_at'];

    protected function casts(): array
    {
        return [
            'minutes' => 'integer',
            'service_ids' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    /** @return HasMany<WalletEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(WalletEntry::class, 'lot_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
