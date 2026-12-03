<?php

namespace App\Domains\Directory;

use App\Models\City;
use App\Models\DirectoryListing;
use App\Models\MassageType;
use App\Models\Neighborhood;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * SEO do diretório: títulos, texto da página e perguntas frequentes
 * montados com os dados reais (sem texto inventado), dados estruturados
 * do Google e o mapa do site.
 */
final class Seo
{
    /**
     * Texto e perguntas da página da cidade, do bairro ou do tipo.
     *
     * @return array{place: string, paragraphs: list<string>, faq: list<array{q: string, a: string}>, count: int}
     */
    public function about(?City $city, ?Neighborhood $hood, ?MassageType $type): array
    {
        $scope = fn (): Builder => DirectoryListing::query()->visible()
            ->when($city !== null, fn (Builder $q) => $q->where('city_id', $city?->id))
            ->when($hood !== null, fn (Builder $q) => $q->where('neighborhood_id', $hood?->id))
            ->when($type !== null, fn (Builder $q) => $q->whereHas('types', fn (Builder $t) => $t->whereKey($type?->id)));

        $count = $scope()->count();
        $place = $this->place($city, $hood);
        $kind = $type !== null ? 'de massagem '.mb_strtolower($type->name) : 'de massagem';

        $paragraphs = [];

        if ($count > 0) {
            $paragraphs[] = sprintf(
                'Os anúncios reúnem %d %s %s %s. Cada perfil mostra fotos, valores, horários de atendimento e avaliações de clientes que foram atendidas, e o contato é direto com a profissional, pelo WhatsApp ou pelo agendamento online.',
                $count,
                $count === 1 ? 'profissional' : 'profissionais',
                $kind,
                $city !== null ? ($hood !== null ? 'em '.$hood->name.', '.$city->name : 'em '.$city->name) : 'na rede',
            );
        }

        $names = $hood === null && $city !== null
            ? Neighborhood::query()->where('city_id', $city->id)
                ->whereIn('id', $scope()->whereNotNull('neighborhood_id')->pluck('neighborhood_id'))
                ->orderBy('name')->limit(6)->pluck('name')->map(fn ($n): string => (string) $n)->values()->all()
            : [];

        if ($names !== []) {
            $paragraphs[] = 'Há profissionais atendendo em '.$this->join($names).'.';
        }

        $prices = $scope()->whereNotNull('price_from_cents')->pluck('price_from_cents')->map(fn ($c): int => (int) $c);
        $faq = [];

        if ($prices->isNotEmpty()) {
            $min = DirectoryListing::money((int) $prices->min());
            $avg = DirectoryListing::money((int) round($prices->sum() / $prices->count()));
            $paragraphs[] = "Os valores começam em {$min}, e a média dos preços iniciais é {$avg}.";
            $faq[] = ['q' => "Quanto custa uma massagem {$place}?", 'a' => "Os valores começam em {$min}. A média dos preços iniciais dos perfis é {$avg}, e cada profissional mostra a própria tabela no perfil."];
        }

        $faq[] = ['q' => 'Como agendar um horário?', 'a' => 'Abra o perfil da profissional e use o botão Agendar horário para escolher dia e hora, ou o botão de contato para falar direto pelo WhatsApp. A profissional confirma o horário com você.'];

        $verified = $scope()->whereNotNull('verified_at')->count();

        if ($count > 0) {
            $faq[] = ['q' => 'Os perfis são verificados?', 'a' => $verified > 0
                ? "{$verified} de {$count} perfis têm o selo de verificada, dado depois que a equipe confere documento e fotos."
                : 'Os perfis passam por análise da equipe antes de aparecer, e o selo de verificada é dado depois da conferência de documento e fotos.'];
        }

        $faq[] = ['q' => 'As avaliações são de clientes reais?', 'a' => 'Sim. Só quem teve o atendimento concluído recebe o link para avaliar, e a equipe confere cada avaliação antes de publicar.'];

        return ['place' => $place, 'paragraphs' => $paragraphs, 'faq' => $faq, 'count' => $count];
    }

    /**
     * @param  array<string, mixed>  $about
     * @return array<string, mixed>
     */
    public function faqSchema(array $about): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $f): array => [
                '@type' => 'Question',
                'name' => $f['q'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
            ], $about['faq']),
        ];
    }

    /**
     * @param  iterable<DirectoryListing>  $listings
     * @param  list<array{name: string, url: string}>  $crumbs
     * @return list<array<string, mixed>>
     */
    public function cityPageSchemas(iterable $listings, array $crumbs): array
    {
        $items = [];
        $i = 1;

        foreach ($listings as $l) {
            $items[] = ['@type' => 'ListItem', 'position' => $i++, 'url' => route('directory.show', $l->slug), 'name' => $l->title];
        }

        return [
            $this->breadcrumbs($crumbs),
            ['@context' => 'https://schema.org', '@type' => 'ItemList', 'itemListElement' => $items],
        ];
    }

    /**
     * @param  list<array{label: string, cents: int}>  $prices
     * @return list<array<string, mixed>>
     */
    public function profileSchemas(DirectoryListing $listing, array $prices): array
    {
        $cents = array_column($prices, 'cents');
        $business = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'HealthAndBeautyBusiness',
            'name' => $listing->title,
            'url' => route('directory.show', $listing->slug),
            'description' => Str::limit((string) ($listing->tagline ?: $listing->description), 200),
            'image' => $listing->allPhotoUrls() ?: null,
            'address' => $listing->city !== null ? [
                '@type' => 'PostalAddress',
                'addressLocality' => $listing->city->name,
                'addressRegion' => $listing->city->state,
                'addressCountry' => 'BR',
            ] : null,
            'priceRange' => $cents !== []
                ? (min($cents) === max($cents) ? DirectoryListing::money(min($cents)) : DirectoryListing::money(min($cents)).' – '.DirectoryListing::money(max($cents)))
                : null,
            'aggregateRating' => $listing->rating_count > 0 ? [
                '@type' => 'AggregateRating',
                'ratingValue' => $listing->rating(),
                'reviewCount' => $listing->rating_count,
                'bestRating' => 5,
            ] : null,
        ]);

        $crumbs = [['name' => 'Início', 'url' => route('directory.home')]];

        if ($listing->city !== null) {
            $crumbs[] = ['name' => $listing->city->name, 'url' => route('directory.city', $listing->city->slug)];
        }

        $crumbs[] = ['name' => $listing->title, 'url' => route('directory.show', $listing->slug)];

        return [$business, $this->breadcrumbs($crumbs)];
    }

    /**
     * @param  list<array{name: string, url: string}>  $crumbs
     * @return array<string, mixed>
     */
    public function breadcrumbs(array $crumbs): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (array $c, int $i): array => [
                '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c['name'], 'item' => $c['url'],
            ], $crumbs, array_keys($crumbs)),
        ];
    }

    /** Mapa do site: cidades, bairros e tipos que têm perfil, e os perfis. Cache de 1 hora. */
    public function sitemap(): string
    {
        return Cache::remember('directory:sitemap', 3600, function (): string {
            $urls = [['loc' => route('directory.home'), 'lastmod' => null, 'priority' => '1.0']];

            $listings = DirectoryListing::query()->visible()->with(['city', 'neighborhood', 'types'])->get();
            $seen = [];

            foreach ($listings as $l) {
                if ($l->city === null) {
                    continue;
                }

                $add = function (string $loc, string $priority) use (&$urls, &$seen): void {
                    if (! isset($seen[$loc])) {
                        $seen[$loc] = true;
                        $urls[] = ['loc' => $loc, 'lastmod' => null, 'priority' => $priority];
                    }
                };

                $add(route('directory.city', $l->city->slug), '0.9');

                if ($l->neighborhood !== null) {
                    $add(route('directory.city.neighborhood', [$l->city->slug, $l->neighborhood->slug]), '0.7');
                }

                foreach ($l->types as $t) {
                    $add(route('directory.city.type', [$l->city->slug, $t->slug]), '0.7');
                }
            }

            foreach ($listings as $l) {
                $urls[] = ['loc' => route('directory.show', $l->slug), 'lastmod' => $l->updated_at?->toAtomString(), 'priority' => '0.8'];
            }

            $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

            foreach ($urls as $u) {
                $xml .= '  <url><loc>'.htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>'
                    .($u['lastmod'] !== null ? '<lastmod>'.$u['lastmod'].'</lastmod>' : '')
                    .'<priority>'.$u['priority']."</priority></url>\n";
            }

            return $xml.'</urlset>'."\n";
        });
    }

    public function robots(): string
    {
        return implode("\n", [
            'User-agent: *',
            'Allow: /',
            'Disallow: /buscar',
            'Disallow: /ir/',
            'Disallow: /anuncio/*/avaliar/',
            '',
            'Sitemap: '.route('directory.sitemap'),
            '',
        ]);
    }

    private function place(?City $city, ?Neighborhood $hood): string
    {
        if ($city === null) {
            return 'em todas as cidades';
        }

        return $hood !== null ? 'em '.$hood->name.', '.$city->name : 'em '.$city->name;
    }

    /** @param  array<int, string>  $names */
    private function join(array $names): string
    {
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names).' e '.$last;
    }
}
