<?php

namespace App\Domains\Scheduling;

use App\Models\Tenant;

/**
 * Configurações de agenda e política de agendamento da profissional
 * (escopo T2 e T6). Guardadas em tenants.settings["scheduling"].
 * Qualquer chave ausente usa o padrão daqui.
 */
final readonly class SchedulingSettings
{
    public const DEFAULTS = [
        // Disponibilidade
        'slot_interval_minutes' => 30,
        'buffer_minutes' => 0,
        'min_notice_hours' => 2,
        'max_advance_days' => 60,
        // Fluxo
        'auto_confirm' => false,
        'prepay_required' => false,
        'payment_window_minutes' => 30,
        'pending_auto_release_hours' => 0,
        // Remarcação e cancelamento
        'allow_reschedule' => true,
        'reschedule_limit' => 1,
        'cancel_min_hours' => 24,
        'retention_percent' => 40,
        'refund_credit_validity_days' => 180,
        // Sinal opcional: a cliente escolhe se paga uma parte antes
        'deposit_enabled' => false,
        'deposit_percent' => 30,
        // Fidelidade: a cada N atendimentos concluídos, crédito de presente
        'loyalty_enabled' => false,
        'loyalty_visits' => 10,
        'loyalty_reward_minutes' => 60,
        'loyalty_reward_validity_days' => 90,
    ];

    /** Regras de validação do formulário do painel. */
    public const RULES = [
        'slot_interval_minutes' => ['required', 'integer', 'in:15,20,30,45,60'],
        'buffer_minutes' => ['required', 'integer', 'min:0', 'max:120'],
        'min_notice_hours' => ['required', 'integer', 'min:0', 'max:720'],
        'max_advance_days' => ['required', 'integer', 'min:1', 'max:365'],
        'auto_confirm' => ['required', 'boolean'],
        'prepay_required' => ['required', 'boolean'],
        'payment_window_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
        'pending_auto_release_hours' => ['required', 'integer', 'min:0', 'max:168'],
        'allow_reschedule' => ['required', 'boolean'],
        'reschedule_limit' => ['required', 'integer', 'min:0', 'max:10'],
        'cancel_min_hours' => ['required', 'integer', 'min:0', 'max:720'],
        'retention_percent' => ['required', 'integer', 'min:0', 'max:100'],
        'refund_credit_validity_days' => ['required', 'integer', 'min:0', 'max:3650'],
        'deposit_enabled' => ['sometimes', 'boolean'],
        'deposit_percent' => ['sometimes', 'integer', 'min:10', 'max:90'],
        'loyalty_enabled' => ['sometimes', 'boolean'],
        'loyalty_visits' => ['sometimes', 'integer', 'min:2', 'max:50'],
        'loyalty_reward_minutes' => ['sometimes', 'integer', 'min:15', 'max:600'],
        'loyalty_reward_validity_days' => ['sometimes', 'integer', 'min:0', 'max:730'],
    ];

    /** @param  array<string, int|bool>  $values */
    private function __construct(private array $values) {}

    public static function for(Tenant $tenant): self
    {
        $stored = $tenant->settings['scheduling'] ?? [];

        return new self(self::normalize(is_array($stored) ? $stored : []));
    }

    /** @param  array<string, mixed>  $values */
    public static function save(Tenant $tenant, array $values): self
    {
        $settings = $tenant->settings ?? [];
        $settings['scheduling'] = self::normalize($values);
        $tenant->forceFill(['settings' => $settings])->save();

        return new self($settings['scheduling']);
    }

    /**
     * Só chaves conhecidas, com o tipo do padrão.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<string, int|bool>
     */
    private static function normalize(array $values): array
    {
        $out = [];

        foreach (self::DEFAULTS as $key => $default) {
            $value = $values[$key] ?? $default;
            $out[$key] = is_bool($default) ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : (int) $value;
        }

        return $out;
    }

    /** @return array<string, int|bool> */
    public function toArray(): array
    {
        return $this->values;
    }

    public function int(string $key): int
    {
        return (int) $this->values[$key];
    }

    public function bool(string $key): bool
    {
        return (bool) $this->values[$key];
    }

    public function slotInterval(): int
    {
        return max(5, $this->int('slot_interval_minutes'));
    }

    public function buffer(): int
    {
        return $this->int('buffer_minutes');
    }

    public function minNoticeHours(): int
    {
        return $this->int('min_notice_hours');
    }

    public function maxAdvanceDays(): int
    {
        return $this->int('max_advance_days');
    }

    public function autoConfirm(): bool
    {
        return $this->bool('auto_confirm');
    }

    public function prepayRequired(): bool
    {
        return $this->bool('prepay_required');
    }

    public function paymentWindowMinutes(): int
    {
        return $this->int('payment_window_minutes');
    }

    public function pendingAutoReleaseHours(): int
    {
        return $this->int('pending_auto_release_hours');
    }

    public function allowReschedule(): bool
    {
        return $this->bool('allow_reschedule');
    }

    public function rescheduleLimit(): int
    {
        return $this->int('reschedule_limit');
    }

    public function cancelMinHours(): int
    {
        return $this->int('cancel_min_hours');
    }

    public function retentionPercent(): int
    {
        return min(100, max(0, $this->int('retention_percent')));
    }

    /** 0 = crédito devolvido não vence. */
    public function refundCreditValidityDays(): int
    {
        return $this->int('refund_credit_validity_days');
    }

    /**
     * Sinal opcional ligado. Com pagamento antecipado obrigatório não faz
     * sentido: a cliente já paga tudo antes.
     */
    public function depositEnabled(): bool
    {
        return $this->bool('deposit_enabled') && ! $this->prepayRequired();
    }

    public function depositPercent(): int
    {
        return min(90, max(10, $this->int('deposit_percent')));
    }

    public function loyaltyEnabled(): bool
    {
        return $this->bool('loyalty_enabled');
    }

    public function loyaltyVisits(): int
    {
        return min(50, max(2, $this->int('loyalty_visits')));
    }

    public function loyaltyRewardMinutes(): int
    {
        return min(600, max(15, $this->int('loyalty_reward_minutes')));
    }

    /** 0 = o presente não vence. */
    public function loyaltyRewardValidityDays(): int
    {
        return $this->int('loyalty_reward_validity_days');
    }
}
