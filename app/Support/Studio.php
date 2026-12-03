<?php

namespace App\Support;

use App\Models\LinkPage;
use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;

/**
 * Identidade visual das páginas públicas da profissional (agendar, pacotes,
 * VIP, packs, conta...). Sem fotos de terceiros: usa as iniciais dela e a
 * cor que ela escolheu na página de links.
 */
final class Studio
{
    public const DEFAULT_ACCENT = '#c9a227';

    public static function tenant(): ?Tenant
    {
        return app(CurrentTenant::class)->get();
    }

    /** Cor de destaque da profissional (#rrggbb). */
    public static function accent(): string
    {
        if (! app(CurrentTenant::class)->check()) {
            return self::DEFAULT_ACCENT;
        }

        $value = LinkPage::query()->first()?->styleValue('accent', self::DEFAULT_ACCENT) ?? self::DEFAULT_ACCENT;

        return preg_match('/^#[0-9a-f]{6}$/i', $value) === 1 ? strtolower($value) : self::DEFAULT_ACCENT;
    }

    /** Preto ou branco, o que for mais legível sobre a cor de destaque. */
    public static function accentInk(string $hex): string
    {
        [$r, $g, $b] = array_map(fn (string $c): float => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
        $lin = fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        $luminance = 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);

        return $luminance > 0.18 ? '#0d0d0d' : '#ffffff';
    }

    /** Até duas iniciais: "Ana Terapias" vira "AT". */
    public static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];
        $letters = array_map(fn (string $w): string => mb_strtoupper(mb_substr($w, 0, 1)), array_slice(array_values(array_filter($words)), 0, 2));

        return implode('', $letters) ?: '✦';
    }
}
