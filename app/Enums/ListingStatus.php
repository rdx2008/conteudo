<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Situação do anúncio no diretório (escopo P9). */
enum ListingStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Published = 'published';
    case Rejected = 'rejected';

    /** Despublicado pela profissional: não volta sozinho. */
    case Unpublished = 'unpublished';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::Pending => 'Em análise',
            self::Published => 'Publicado',
            self::Rejected => 'Recusado',
            self::Unpublished => 'Despublicado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft, self::Unpublished => 'gray',
            self::Pending => 'warning',
            self::Published => 'success',
            self::Rejected => 'danger',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft, self::Unpublished => 'neutral',
            self::Pending => 'warning',
            self::Published => 'success',
            self::Rejected => 'danger',
        };
    }
}
