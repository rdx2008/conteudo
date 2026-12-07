<?php

namespace App\Support;

/**
 * Textos dos scripts públicos que mudam com o idioma. A página injeta
 * window.I18N com a tradução de cada um só quando está em inglês.
 */
final class JsStrings
{
    public const DIRECTORY = [
        'Compartilhar',
        'Disponível agora',
        'Link copiado',
        'Mostrar mais',
        'Nenhuma cidade com anúncios',
        'Ninguém com estes filtros nesta área. Afaste o mapa ou desmarque “Só o que aparece no mapa”.',
        'Ninguém com estes filtros. Tente limpar alguns filtros.',
        'Não foi possível usar a sua localização. Você pode permitir nas configurações do navegador, navegar pelo mapa ou buscar pelo bairro.',
        'Salvar',
        'Salvo',
        'Seu navegador não informa a localização. Navegue pelo mapa ou use a busca.',
        'Use a sua localização para filtrar por distância',
        'Verificada',
        'Você está aqui',
        'a partir de',
        'anúncio',
        'anúncios',
        'até 10 km',
        'até 2 km',
        'até 5 km',
        'com estes filtros',
        'nesta área do mapa',
        'profissionais',
        'profissional',
    ];

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    public static function map(array $keys): array
    {
        $out = [];

        foreach ($keys as $key) {
            $out[$key] = (string) __($key);
        }

        return $out;
    }
}
