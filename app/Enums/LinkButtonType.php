<?php

namespace App\Enums;

/**
 * Botões do link na bio (escopo T13). Os pré-definidos só aparecem com o
 * módulo correspondente ativo; os livres são no máximo dois.
 */
enum LinkButtonType: string
{
    case Booking = 'booking';
    case WhatsApp = 'whatsapp';
    case Instagram = 'instagram';
    case Site = 'site';
    case Packages = 'packages';
    case Vault = 'vault';
    case Vip = 'vip';
    case Video = 'video';
    case Custom = 'custom';

    public const MAX_CUSTOM = 2;

    public function defaultLabel(): string
    {
        return match ($this) {
            self::Booking => 'Agendar horário',
            self::WhatsApp => 'Falar no WhatsApp',
            self::Instagram => 'Instagram',
            self::Site => 'Meu site',
            self::Packages => 'Pacotes de horas',
            self::Vault => 'Packs exclusivos',
            self::Vip => 'Clube VIP',
            self::Video => 'Vídeo chamada',
            self::Custom => 'Link',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Booking => '◎',
            self::WhatsApp => '✆',
            self::Instagram => '◉',
            self::Site => '✦',
            self::Packages => '❖',
            self::Vault => '✧',
            self::Vip => '♛',
            self::Video => '▶',
            self::Custom => '↗',
        };
    }

    /** Final do link curto: curto.bio/{profissional}-{isto}. */
    public function slugHint(): string
    {
        return match ($this) {
            self::Booking => 'agendar',
            self::WhatsApp => 'whatsapp',
            self::Instagram => 'instagram',
            self::Site => 'site',
            self::Packages => 'pacotes',
            self::Vault => 'packs',
            self::Vip => 'vip',
            self::Video => 'video',
            self::Custom => 'link',
        };
    }

    /** Módulo exigido para o botão aparecer. */
    public function module(): ?Module
    {
        return match ($this) {
            self::Booking => Module::Scheduling,
            self::Packages => Module::Packages,
            self::Vault => Module::Vault,
            self::Vip => Module::Vip,
            self::Video => Module::Streaming,
            default => null,
        };
    }

    /**
     * Os pré-definidos, na ordem padrão da página.
     *
     * @return list<self>
     */
    public static function predefined(): array
    {
        return [self::Booking, self::WhatsApp, self::Site, self::Packages, self::Vip, self::Video, self::Vault, self::Instagram];
    }
}
