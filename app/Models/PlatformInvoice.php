<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Fatura da mensalidade da plataforma. Escrita só pela camada de
 * plataforma (agência), por isso sem o escopo de tenant: o painel da
 * profissional filtra explicitamente pelo tenant atual.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $number
 * @property string $token
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property Carbon $due_date
 * @property int $subtotal_cents
 * @property int $discount_cents
 * @property int $total_cents
 * @property InvoiceStatus $status
 * @property Carbon|null $paid_at
 * @property string $kind subscription | boost | addon
 * @property int $credit_used_cents
 * @property-read Tenant $tenant
 */
class PlatformInvoice extends Model
{
    protected $fillable = [
        'tenant_id',
        'period_start',
        'period_end',
        'due_date',
        'subtotal_cents',
        'discount_cents',
        'total_cents',
        'status',
        'paid_at',
        'kind',
        'credit_used_cents',
    ];

    public const SUBSCRIPTION = 'subscription';

    public const BOOST = 'boost';

    public const ADDON = 'addon';

    protected $hidden = ['token'];

    protected static function booted(): void
    {
        static::creating(function (PlatformInvoice $invoice): void {
            $invoice->token ??= Str::random(48);
            $invoice->number ??= 'MBP-'.strtoupper(Str::random(8));
        });
    }

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'due_date' => 'date',
            'subtotal_cents' => 'integer',
            'discount_cents' => 'integer',
            'total_cents' => 'integer',
            'credit_used_cents' => 'integer',
            'status' => InvoiceStatus::class,
            'paid_at' => 'datetime',
        ];
    }

    /**
     * Só as faturas de mensalidade (o ciclo de cobrança ignora destaque).
     *
     * @param  Builder<PlatformInvoice>  $query
     */
    public function scopeSubscription($query): void
    {
        $query->where('kind', self::SUBSCRIPTION);
    }

    public function isBoost(): bool
    {
        return $this->kind === self::BOOST;
    }

    public function isSubscription(): bool
    {
        return $this->kind === self::SUBSCRIPTION;
    }

    /** Nome do que a fatura cobra, para a página e para o Asaas. */
    public function kindLabel(): string
    {
        return match ($this->kind) {
            self::BOOST => 'Destaque no diretório',
            self::ADDON => 'Domínio próprio',
            default => 'Mensalidade',
        };
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasMany<PlatformInvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PlatformInvoiceItem::class);
    }

    /** @return MorphMany<Payment, $this> */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    public function payUrl(): string
    {
        return route('platform.invoice.show', ['token' => $this->token]);
    }
}
