<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TenantStatus: string implements HasColor, HasLabel
{
    /** Cadastrada, aguardando o primeiro pagamento. */
    case Pending = 'pending';

    case Active = 'active';

    /** Fatura vencida, ainda dentro da carência. Módulos continuam ativos. */
    case Overdue = 'overdue';

    /** Carência expirada. Módulos desligados e site fora do ar. */
    case Suspended = 'suspended';

    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Active => 'Ativa',
            self::Overdue => 'Inadimplente',
            self::Suspended => 'Suspensa',
            self::Canceled => 'Cancelada',
        };
    }

    /** Pode usar os módulos contratados? */
    public function allowsModules(): bool
    {
        return $this === self::Active || $this === self::Overdue;
    }

    /** O site público fica no ar? */
    public function isPubliclyAvailable(): bool
    {
        return $this === self::Active || $this === self::Overdue;
    }

    /** Cor do badge no painel admin. */
    public function color(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Active => 'success',
            self::Overdue => 'warning',
            self::Suspended, self::Canceled => 'danger',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return $this->color();
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
