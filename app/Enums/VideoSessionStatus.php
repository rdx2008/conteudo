<?php

namespace App\Enums;

/**
 * Sessão de vídeo (escopo, seção 8.3).
 *
 * scheduled ──ambos entraram──▶ started ──▶ ended | ended_by_pro | ended_by_client | ended_no_credit
 *     ├─profissional não veio em 5 min──▶ cancelled_no_pro      (devolve tudo)
 *     └─cliente não veio em 5 min───────▶ cancelled_no_client   (cobra 1 bloco)
 */
enum VideoSessionStatus: string
{
    case Scheduled = 'scheduled';
    case Started = 'started';
    case Ended = 'ended';
    case EndedByPro = 'ended_by_pro';
    case EndedByClient = 'ended_by_client';
    case EndedNoCredit = 'ended_no_credit';
    case CancelledNoPro = 'cancelled_no_pro';
    case CancelledNoClient = 'cancelled_no_client';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Agendada',
            self::Started => 'Em andamento',
            self::Ended => 'Concluída',
            self::EndedByPro => 'Encerrada pela profissional',
            self::EndedByClient => 'Encerrada pelo cliente',
            self::EndedNoCredit => 'Encerrada por falta de minutos',
            self::CancelledNoPro => 'Cancelada: profissional ausente',
            self::CancelledNoClient => 'Cancelada: cliente ausente',
            self::Cancelled => 'Cancelada',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Scheduled => 'warning',
            self::Started, self::Ended, self::EndedByPro, self::EndedByClient => 'success',
            self::EndedNoCredit, self::CancelledNoClient => 'danger',
            self::CancelledNoPro, self::Cancelled => 'neutral',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Scheduled, self::Started], true);
    }
}
