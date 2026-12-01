<?php

namespace App\Domains\Platform;

use App\Enums\CouponType;
use App\Models\Coupon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Cupom de transição (escopo, seção 14): a agência gera um cupom de uso
 * único para a profissional que já era cliente no WordPress. Ele só vale
 * para o e-mail informado e vence se não for usado.
 */
final class TransitionCoupon
{
    public const PREFIX = 'TRANSICAO-';

    public function issue(
        string $email,
        CouponType $type,
        int $value,
        int $validForDays = 60,
        ?string $note = null,
    ): Coupon {
        $email = mb_strtolower(trim($email));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('E-mail inválido.');
        }

        if ($value < 1 || ($type === CouponType::Percent && $value > 100)) {
            throw new InvalidArgumentException('Valor do cupom fora do intervalo.');
        }

        $coupon = Coupon::query()->create([
            'code' => $this->uniqueCode(),
            'type' => $type,
            'value' => $value,
            'max_uses' => 1,
            'valid_until' => CarbonImmutable::today((string) config('platform.default_timezone'))->addDays(max(1, $validForDays)),
            'is_active' => true,
            'restricted_email' => $email,
            'note' => $note !== null && trim($note) !== '' ? Str::limit(trim($note), 250, '') : null,
        ]);

        app(Audit::class)->record('coupon.transition', $coupon, after: [
            'code' => $coupon->code,
            'email' => $email,
            'benefit' => $coupon->describe(),
        ]);

        return $coupon;
    }

    private function uniqueCode(): string
    {
        do {
            // Sem 0/O e 1/I, para ditar por telefone sem confusão.
            $code = self::PREFIX.collect(range(1, 6))
                ->map(fn (): string => 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)])
                ->implode('');
        } while (Coupon::query()->where('code', $code)->exists());

        return $code;
    }
}
