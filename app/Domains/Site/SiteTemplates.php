<?php

namespace App\Domains\Site;

use App\Models\Tenant;

/**
 * Catálogo de templates do site público (escopo T17).
 *
 * O template vem da escolha da profissional (settings.site.template), ou
 * do padrão do plano, ou do premium. O conteúdo editável junta o que a
 * profissional salvou com os textos padrão do template.
 */
final class SiteTemplates
{
    public const DEFAULT = 'premium';

    /** @var array<string, string> chave => nome exibido */
    public const CATALOG = [
        'premium' => 'Premium (vídeo, dourado e preto)',
        'simples' => 'Simples (lista de serviços)',
    ];

    /**
     * Seções do template premium, na ordem padrão. A capa vem sempre
     * primeiro e o rodapé por último.
     *
     * @var array<string, string>
     */
    public const SECTIONS = [
        'about' => 'Sobre',
        'gallery' => 'Galeria de fotos (as fotos do Meu anúncio)',
        'services' => 'Carta de serviços',
        'quote' => 'Frase em destaque',
        'packages' => 'Pacotes e experiência personalizada',
        'exclusive' => 'Universo exclusivo (packs, VIP, vídeo)',
        'booking' => 'Agendamento',
    ];

    /** Textos editáveis e o limite de cada um. */
    public const TEXT_FIELDS = [
        'hero_eyebrow' => 60,
        'hero_title' => 60,
        'hero_highlight' => 40,
        'hero_text' => 300,
        'about_title' => 60,
        'about_text' => 2000,
        'quote' => 200,
        'whatsapp_text' => 200,
        'seo_title' => 70,
        'seo_description' => 170,
    ];

    /** Mídias enviadas pela profissional (campo => vídeo?). */
    public const MEDIA_FIELDS = [
        'logo' => false,
        'hero_image' => false,
        'hero_video' => true,
        'about_image' => false,
        'quote_image' => false,
    ];

    public function key(Tenant $tenant): string
    {
        $chosen = $this->saved($tenant)['template'] ?? $tenant->plan?->site_template_key;

        return is_string($chosen) && array_key_exists($chosen, self::CATALOG) ? $chosen : self::DEFAULT;
    }

    /** @return view-string */
    public function view(Tenant $tenant): string
    {
        return match ($this->key($tenant)) {
            'simples' => 'tenant.site.simples',
            default => 'tenant.site.premium',
        };
    }

    /**
     * Conteúdo do site com os padrões preenchidos.
     *
     * @return array<string, string|null>
     */
    public function content(Tenant $tenant): array
    {
        $saved = array_filter($this->saved($tenant), fn ($value) => is_string($value) && trim($value) !== '');

        return array_merge(self::defaults(), $saved);
    }

    /**
     * Seções visíveis, na ordem escolhida. Seção nova no catálogo entra no
     * fim, para a profissional não perder nada ao atualizarmos o template.
     *
     * @return list<string>
     */
    public function sections(Tenant $tenant): array
    {
        $saved = $this->saved($tenant);
        $order = is_array($saved['sections'] ?? null) ? array_values(array_filter($saved['sections'], 'is_string')) : [];
        $hidden = is_array($saved['hidden_sections'] ?? null) ? $saved['hidden_sections'] : [];

        return array_values(array_diff(self::completeOrder($order), $hidden));
    }

    /**
     * Ordem completa (com as ocultas) para o editor.
     *
     * @return list<array{key: string, label: string, visible: bool}>
     */
    public function sectionsForEditor(Tenant $tenant): array
    {
        $saved = $this->saved($tenant);
        $order = is_array($saved['sections'] ?? null) ? $saved['sections'] : [];
        $hidden = is_array($saved['hidden_sections'] ?? null) ? $saved['hidden_sections'] : [];
        $order = self::completeOrder(array_values(array_filter($order, 'is_string')));

        return array_map(fn (string $key): array => [
            'key' => $key,
            'label' => self::SECTIONS[$key],
            'visible' => ! in_array($key, $hidden, true),
        ], $order);
    }

    /**
     * Ordem salva + seções novas. Uma seção que não existia quando a
     * profissional salvou a ordem entra logo depois da vizinha de cima no
     * padrão (a galeria aparece depois do "Sobre", não no fim da página).
     *
     * @param  list<string>  $saved
     * @return list<string>
     */
    private static function completeOrder(array $saved): array
    {
        $order = array_values(array_unique(array_intersect($saved, array_keys(self::SECTIONS))));
        $previous = null;

        foreach (array_keys(self::SECTIONS) as $key) {
            if (! in_array($key, $order, true)) {
                $at = $previous === null ? 0 : (int) array_search($previous, $order, true) + 1;
                array_splice($order, $at, 0, [$key]);
            }
            $previous = $key;
        }

        return $order;
    }

    /**
     * Grava as chaves informadas em settings.site, mantendo as outras.
     *
     * @param  array<string, mixed>  $values
     */
    public function save(Tenant $tenant, array $values): void
    {
        $settings = $tenant->settings ?? [];
        $settings['site'] = array_merge($this->saved($tenant), $values);
        $tenant->forceFill(['settings' => $settings])->save();
    }

    /** @return array<string, mixed> */
    public function saved(Tenant $tenant): array
    {
        $settings = $tenant->settings ?? [];

        return is_array($settings['site'] ?? null) ? $settings['site'] : [];
    }

    /** @return array<string, string|null> */
    public static function defaults(): array
    {
        return [
            'logo' => null,
            'hero_eyebrow' => 'Experiências exclusivas',
            'hero_title' => 'Desperte seus',
            'hero_highlight' => 'Sentidos',
            'hero_text' => 'Uma jornada de conexão, relaxamento profundo e prazer consciente. Onde o tempo para e a elegância encontra a intimidade.',
            'hero_image' => '/site-assets/casal-vermelho.webp',
            'hero_video' => '/site-assets/hero.mp4',
            'about_title' => 'A Arte do Toque',
            'about_text' => "Mais do que um atendimento, ofereço um refúgio. Utilizo técnicas ancestrais de Tantra, Nuru e Yoni para reconectar corpo e mente.\n\nEm um ambiente climatizado, seguro e extremamente discreto, você será guiado por uma experiência sensorial única, focada inteiramente no seu bem-estar e prazer.",
            'about_image' => '/site-assets/retrato-vinho.webp',
            'quote' => 'Onde o tempo para e a elegância encontra a intimidade.',
            'quote_image' => '/site-assets/casal-neon.webp',
            'whatsapp_text' => 'Olá, gostaria de criar uma experiência personalizada.',
            'seo_title' => null,
            'seo_description' => null,
        ];
    }
}
