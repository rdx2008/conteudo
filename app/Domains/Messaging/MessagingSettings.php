<?php

namespace App\Domains\Messaging;

use App\Models\Tenant;

/**
 * Preferências de notificação da profissional (escopo T14 e T15),
 * guardadas em tenants.settings["messaging"].
 */
final readonly class MessagingSettings
{
    public const DEFAULTS = [
        'notify_customer' => true,
        'notify_professional' => true,
        'reminder_hours' => 24,
        'monthly_report' => true,
        // Reativação de clientes que sumiram (Fase 11): desligada até a
        // profissional ligar.
        'reactivation' => false,
        'reactivation_days' => 45,
    ];

    /** Dias sem atendimento para a cliente receber o convite de volta. */
    public const REACTIVATION_DAYS = [30, 45, 60, 90];

    public const RULES = [
        'notify_customer' => ['required', 'boolean'],
        'notify_professional' => ['required', 'boolean'],
        'reminder_hours' => ['required', 'integer', 'in:0,2,3,6,12,24,48'],
        'monthly_report' => ['required', 'boolean'],
    ];

    /** @param  array<string, int|bool>  $values */
    private function __construct(private array $values) {}

    public static function for(Tenant $tenant): self
    {
        $stored = $tenant->settings['messaging'] ?? [];

        return new self(self::normalize(is_array($stored) ? $stored : []));
    }

    /** @param  array<string, mixed>  $values */
    public static function save(Tenant $tenant, array $values): self
    {
        $settings = $tenant->settings ?? [];
        $settings['messaging'] = self::normalize(array_merge(self::for($tenant)->all(), $values));
        $tenant->forceFill(['settings' => $settings])->save();

        return new self($settings['messaging']);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<string, int|bool>
     */
    private static function normalize(array $values): array
    {
        $out = [];

        foreach (self::DEFAULTS as $key => $default) {
            $value = $values[$key] ?? $default;
            $out[$key] = is_bool($default) ? (bool) $value : (int) $value;
        }

        return $out;
    }

    /** @return array<string, int|bool> */
    public function all(): array
    {
        return $this->values;
    }

    public function notifyCustomer(): bool
    {
        return (bool) $this->values['notify_customer'];
    }

    public function notifyProfessional(): bool
    {
        return (bool) $this->values['notify_professional'];
    }

    /** 0 = sem lembrete. */
    public function reminderHours(): int
    {
        return (int) $this->values['reminder_hours'];
    }

    public function monthlyReport(): bool
    {
        return (bool) $this->values['monthly_report'];
    }

    public function reactivation(): bool
    {
        return (bool) $this->values['reactivation'];
    }

    public function reactivationDays(): int
    {
        $days = (int) $this->values['reactivation_days'];

        return in_array($days, self::REACTIVATION_DAYS, true) ? $days : 45;
    }
}
