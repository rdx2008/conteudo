<?php

namespace App\Enums;

/**
 * Catálogo único de módulos vendáveis.
 *
 * É o contrato entre a camada de assinatura (planos, add-ons) e as
 * funcionalidades do painel. Substitui os dois catálogos divergentes do
 * legado (MBP_Modules e MBPP_Modules).
 */
enum Module: string
{
    case Scheduling = 'scheduling';
    case Bio = 'bio';
    case Packages = 'packages';
    case Vault = 'vault';
    case Vip = 'vip';
    case Streaming = 'streaming';
    case Directory = 'directory';

    public function label(): string
    {
        return match ($this) {
            self::Scheduling => 'Agendamentos',
            self::Bio => 'Link na Bio',
            self::Packages => 'Pacotes de Crédito',
            self::Vault => 'Packs +18',
            self::Vip => 'Planos VIP',
            self::Streaming => 'Vídeo Chamada',
            self::Directory => 'Anúncio na Rede',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Scheduling => 'Calendário, agendamentos, clientes e serviços.',
            self::Bio => 'Página de links com encurtador da rede e contagem de cliques.',
            self::Packages => 'Venda de pacotes de horas (créditos) para os clientes.',
            self::Vault => 'Conteúdo digital exclusivo monetizado (fotos e vídeos).',
            self::Vip => 'Assinaturas VIP para clientes, com acesso a conteúdo e créditos.',
            self::Streaming => 'Atendimento por vídeo via Jitsi cobrado em minutos.',
            self::Directory => 'Anúncio no portal da rede com botão Agendar.',
        };
    }

    /** Ícone usado no menu do painel. */
    public function icon(): string
    {
        return match ($this) {
            self::Scheduling => '📅',
            self::Bio => '🔗',
            self::Packages => '🎫',
            self::Vault => '🔞',
            self::Vip => '🏆',
            self::Streaming => '📹',
            self::Directory => '📍',
        };
    }

    /** Módulos base vêm em todo plano e não podem ser removidos. */
    public function isBase(): bool
    {
        return in_array($this, self::base(), true);
    }

    /** @return list<self> */
    public static function base(): array
    {
        return [self::Scheduling, self::Bio];
    }

    /**
     * Normaliza uma lista vinda de formulário ou banco: descarta valores
     * desconhecidos, remove duplicados e garante os módulos base.
     *
     * @param  iterable<self|string>  $values
     * @return list<self>
     */
    public static function sanitize(iterable $values): array
    {
        $selected = [];

        foreach ($values as $value) {
            $module = $value instanceof self ? $value : self::tryFrom((string) $value);

            if ($module !== null) {
                $selected[$module->value] = true;
            }
        }

        foreach (self::base() as $base) {
            $selected[$base->value] = true;
        }

        // Ordem estável: a mesma da declaração do enum.
        return array_values(array_filter(
            self::cases(),
            fn (self $case): bool => isset($selected[$case->value]),
        ));
    }

    /** @return array<string, string> valor => rótulo, para selects. */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
