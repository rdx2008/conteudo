<?php

namespace App\Models;

use App\Enums\CouponType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Cupom de cadastro da plataforma (escopo P5).
 *
 * @property int $id
 * @property string $code
 * @property CouponType $type
 * @property int $value percent: 1-100 · fixed: centavos · trial: dias
 * @property int|null $max_uses
 * @property int $used_count
 * @property Carbon|null $valid_until
 * @property bool $is_active
 * @property string|null $restricted_email cupom de transição: só este e-mail usa
 * @property string|null $note
 */
class Coupon extends Model
{
    protected $fillable = ['code', 'type', 'value', 'max_uses', 'used_count', 'valid_until', 'is_active', 'restricted_email', 'note'];

    protected static function booted(): void
    {
        static::saving(function (Coupon $coupon): void {
            $coupon->code = mb_strtoupper(trim($coupon->code));

            if ($coupon->restricted_email !== null) {
                $coupon->restricted_email = mb_strtolower(trim($coupon->restricted_email)) ?: null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'value' => 'integer',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'valid_until' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /** Desconto sobre o valor da 1ª cobrança. Trial não desconta: adia. */
    public function discountFor(int $amountCents): int
    {
        return match ($this->type) {
            CouponType::Percent => (int) round($amountCents * min(100, $this->value) / 100),
            CouponType::Fixed => min($amountCents, $this->value),
            CouponType::Trial => 0,
        };
    }

    public function describe(): string
    {
        return match ($this->type) {
            CouponType::Percent => $this->value.'% de desconto na 1ª mensalidade',
            CouponType::Fixed => 'R$ '.number_format($this->value / 100, 2, ',', '.').' de desconto na 1ª mensalidade',
            CouponType::Trial => $this->value.' dias grátis',
        };
    }
}
