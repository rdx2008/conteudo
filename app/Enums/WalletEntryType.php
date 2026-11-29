<?php

namespace App\Enums;

/**
 * Tipos de lançamento da carteira (escopo, T7). O sinal fica no valor:
 * credit, release, refund e adjust positivo somam; reserve, consume,
 * expire e adjust negativo subtraem.
 */
enum WalletEntryType: string
{
    /** Entrada de um lote novo (pacote, ajuste manual positivo). */
    case Credit = 'credit';

    /** Minutos separados para um agendamento ainda não atendido. */
    case Reserve = 'reserve';

    /** Reserva devolvida ao lote de origem (cancelamento, recusa). */
    case Release = 'release';

    /** Reserva convertida em uso definitivo (atendimento, retenção). */
    case Consume = 'consume';

    /** Valor pago em dinheiro devolvido como crédito (lote novo). */
    case Refund = 'refund';

    /** Saldo de lote vencido. */
    case Expire = 'expire';

    /** Ajuste manual da profissional, com motivo. */
    case Adjust = 'adjust';

    public function label(): string
    {
        return match ($this) {
            self::Credit => 'Crédito',
            self::Reserve => 'Reserva',
            self::Release => 'Devolução de reserva',
            self::Consume => 'Uso',
            self::Refund => 'Reembolso em crédito',
            self::Expire => 'Expirado',
            self::Adjust => 'Ajuste manual',
        };
    }
}
