<?php

namespace App\Domains\Safety;

use App\Models\Tenant;
use App\Support\Phone;

/**
 * Contato de confiança da profissional, em tenants.settings["safety"].
 * Desligado por padrão: ela liga e escolhe quem acompanha.
 */
final readonly class SafetySettings
{
    public const GRACE_OPTIONS = [15, 30, 45, 60];

    public const RULES = [
        'enabled' => ['required', 'boolean'],
        'contact_name' => ['required_if:enabled,true', 'nullable', 'string', 'max:40'],
        'contact_phone' => ['required_if:enabled,true', 'nullable', 'string', 'max:20'],
        'grace_minutes' => ['required', 'integer', 'in:15,30,45,60'],
        'share_client_phone' => ['required', 'boolean'],
        'place' => ['nullable', 'string', 'max:160'],
    ];

    /** @param  array{enabled: bool, contact_name: string, contact_phone: string, grace_minutes: int, share_client_phone: bool, place: string}  $values */
    private function __construct(public array $values) {}

    public static function for(Tenant $tenant): self
    {
        $stored = $tenant->settings['safety'] ?? [];

        return new self(self::normalize(is_array($stored) ? $stored : []));
    }

    /** @param  array<string, mixed>  $values */
    public static function save(Tenant $tenant, array $values): self
    {
        $settings = $tenant->settings ?? [];
        $settings['safety'] = self::normalize($values);
        $tenant->forceFill(['settings' => $settings])->save();

        return new self($settings['safety']);
    }

    /**
     * @param  array<array-key, mixed>  $v
     * @return array{enabled: bool, contact_name: string, contact_phone: string, grace_minutes: int, share_client_phone: bool, place: string}
     */
    private static function normalize(array $v): array
    {
        $grace = (int) ($v['grace_minutes'] ?? 30);

        return [
            'enabled' => filter_var($v['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'contact_name' => trim((string) ($v['contact_name'] ?? '')),
            'contact_phone' => trim((string) ($v['contact_phone'] ?? '')),
            'grace_minutes' => in_array($grace, self::GRACE_OPTIONS, true) ? $grace : 30,
            'share_client_phone' => filter_var($v['share_client_phone'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'place' => trim((string) ($v['place'] ?? '')),
        ];
    }

    /** Ligado e com um WhatsApp válido para avisar. */
    public function active(): bool
    {
        return $this->values['enabled'] && $this->contactNumber() !== null;
    }

    public function contactNumber(): ?string
    {
        return Phone::whatsapp($this->values['contact_phone']);
    }

    public function contactName(): string
    {
        return $this->values['contact_name'] !== '' ? $this->values['contact_name'] : 'Seu contato';
    }

    public function graceMinutes(): int
    {
        return $this->values['grace_minutes'];
    }

    public function shareClientPhone(): bool
    {
        return $this->values['share_client_phone'];
    }

    public function place(): string
    {
        return $this->values['place'];
    }
}
