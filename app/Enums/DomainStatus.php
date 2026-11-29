<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Situação de um domínio próprio (escopo P8). Subdomínios da plataforma
 * ficam sempre "active".
 */
enum DomainStatus: string implements HasColor, HasLabel
{
    /** A profissional pediu para a agência registrar o domínio. */
    case Requested = 'requested';

    /** A agência está registrando no Registro.br. */
    case AwaitingRegistration = 'awaiting_registration';

    /** Registrado; falta apontar o DNS. */
    case AwaitingDns = 'awaiting_dns';

    case Active = 'active';

    /** Ativo, vence em menos de 30 dias. */
    case Expiring = 'expiring';

    case Expired = 'expired';

    public function getLabel(): string
    {
        return match ($this) {
            self::Requested => 'Registro solicitado',
            self::AwaitingRegistration => 'Em registro',
            self::AwaitingDns => 'Aguardando DNS',
            self::Active => 'Ativo',
            self::Expiring => 'Vencendo',
            self::Expired => 'Vencido',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Requested, self::AwaitingRegistration => 'info',
            self::AwaitingDns, self::Expiring => 'warning',
            self::Active => 'success',
            self::Expired => 'danger',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Requested, self::AwaitingRegistration => 'info',
            self::AwaitingDns, self::Expiring => 'warning',
            self::Active => 'success',
            self::Expired => 'danger',
        };
    }

    /** Domínio que já responde pelo site. */
    public function isLive(): bool
    {
        return in_array($this, [self::Active, self::Expiring], true);
    }
}
