<?php

namespace App\Enums;

/** Papel de um usuário dentro de um tenant. */
enum TenantRole: string
{
    case Owner = 'owner';

    /** Atendente: agenda e clientes, sem financeiro nem configurações. */
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Profissional',
            self::Staff => 'Atendente',
        };
    }
}
