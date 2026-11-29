<?php

namespace App\Models;

use App\Enums\ChargeStatus;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Cobrança no gateway. Polimórfica: hoje pertence a um Order (venda da
 * profissional); na Fase 3 também a faturas da plataforma. Sem tenant_id:
 * é sempre lida a partir do dono (payable), que já é isolado.
 *
 * @property int $id
 * @property string $payable_type
 * @property int $payable_id
 * @property string $gateway
 * @property string|null $environment
 * @property string|null $gateway_charge_id
 * @property PaymentMethod $method
 * @property int $amount_cents
 * @property ChargeStatus $status
 * @property string|null $pix_qr base64 da imagem PNG do QR code
 * @property string|null $pix_copy_paste
 * @property string|null $invoice_url
 * @property Carbon|null $paid_at
 * @property array<string, mixed>|null $raw
 */
class Payment extends Model
{
    protected $fillable = [
        'gateway',
        'environment',
        'gateway_charge_id',
        'method',
        'amount_cents',
        'status',
        'pix_qr',
        'pix_copy_paste',
        'invoice_url',
        'paid_at',
        'raw',
    ];

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => ChargeStatus::class,
            'amount_cents' => 'integer',
            'paid_at' => 'datetime',
            'raw' => 'array',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function payable(): MorphTo
    {
        return $this->morphTo();
    }
}
