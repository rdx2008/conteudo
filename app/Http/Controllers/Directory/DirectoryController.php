<?php

namespace App\Http\Controllers\Directory;

use App\Domains\Directory\AvailabilityAlerts;
use App\Domains\Directory\DirectoryListings;
use App\Domains\Directory\DirectoryReviews;
use App\Domains\Directory\ListingHours;
use App\Domains\Directory\Seo;
use App\Domains\Growth\ListingStats;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AgeVerified;
use App\Models\City;
use App\Models\DirectoryAlert;
use App\Models\DirectoryListing;
use App\Models\DirectoryReview;
use App\Models\MassageType;
use App\Models\Neighborhood;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Portal público do diretório da rede (escopo P9): página por cidade com
 * bairros e filtros, perfil do anúncio, contato e avaliações.
 */
final class DirectoryController extends Controller
{
    public function __construct(
        private readonly DirectoryListings $listings,
        private readonly DirectoryReviews $reviews,
        private readonly ListingStats $stats,
        private readonly Seo $seo,
    ) {}

    /** Página inicial: todas as cidades. ?cidade=slug antigo vira a URL da cidade. */
    public function index(Request $request): View|RedirectResponse
    {
        $legacy = $request->string('cidade')->toString();

        if ($legacy !== '' && City::query()->where('slug', $legacy)->exists()) {
            return redirect()->route('directory.city', ['city' => $legacy, ...$request->except('cidade')], 301);
        }

        return $this->listing($request, null);
    }

    /**
     * Perto de mim. Segurança da profissional: só quem ligou "Aparecer no
     * mapa", e o ponto é o CENTRO do bairro (ou da cidade), nunca o
     * endereço. Quem é do mesmo bairro fica junto num ponto só. A
     * localização do cliente é usada só no navegador dele.
     */
    public function map(): View
    {
        $listings = DirectoryListing::query()->visible()
            ->where('show_on_map', true)
            ->with(['city', 'neighborhood', 'types'])
            ->get();

        $places = [];

        foreach ($listings as $a) {
            $hood = $a->neighborhood;
            $useHood = $hood !== null && $hood->lat !== null && $hood->lng !== null;
            $lat = $useHood ? $hood->lat : $a->city?->lat;
            $lng = $useHood ? $hood->lng : $a->city?->lng;

            if ($lat === null || $lng === null || $a->city === null) {
                continue;
            }

            $key = $useHood ? 'n'.$hood->id : 'c'.$a->city->id;
            $places[$key] ??= [
                'name' => $useHood ? $hood->name : 'Centro de '.$a->city->name,
                'city' => $a->city->label(),
                'cityId' => $a->city->id,
                // Centro da cidade: com o mapa afastado, os bairros viram um ponto só.
                'cityLat' => $a->city->lat !== null ? round($a->city->lat, 4) : round($lat, 4),
                'cityLng' => $a->city->lng !== null ? round($a->city->lng, 4) : round($lng, 4),
                'lat' => round($lat, 4),
                'lng' => round($lng, 4),
                'items' => [],
            ];
            $places[$key]['items'][] = [
                'title' => $a->title,
                'url' => route('directory.show', $a->slug),
                'cover' => $a->coverUrl(),
                'types' => $a->types->pluck('name')->take(3)->implode(' · '),
                'typeIds' => $a->types->pluck('id')->all(),
                'price' => $a->price_from_cents !== null ? DirectoryListing::money($a->price_from_cents) : null,
                'priceCents' => $a->price_from_cents,
                'rating' => $a->rating_count > 0 ? number_format($a->rating(), 1, ',', '') : null,
                'ratingValue' => $a->rating_count > 0 ? round($a->rating(), 2) : 0,
                'ratingCount' => $a->rating_count,
                'locations' => $a->service_locations ?? [],
                'verified' => $a->isVerified(),
                'available' => $a->isAvailableNow(),
                'boosted' => $a->isBoosted(),
            ];
        }

        return view('directory.map', [
            'places' => array_values($places),
            'types' => MassageType::query()->orderBy('name')->get(['id', 'name']),
            'locations' => DirectoryListing::LOCATIONS,
            'priceRanges' => DirectoryListing::PRICE_RANGES,
        ]);
    }

    /**
     * /sorocaba-sp, /sorocaba-sp/centro (bairro) e /sorocaba-sp/tipo/nuru.
     * ?bairro= e ?tipo= antigos viram o endereço limpo.
     */
    public function city(Request $request, string $city): View|RedirectResponse
    {
        return $this->cityPage($request, $city, null, null);
    }

    public function neighborhood(Request $request, string $city, string $neighborhood): View|RedirectResponse
    {
        return $this->cityPage($request, $city, $neighborhood, null);
    }

    public function type(Request $request, string $city, string $type): View|RedirectResponse
    {
        return $this->cityPage($request, $city, null, $type);
    }

    private function cityPage(Request $request, string $city, ?string $neighborhood, ?string $type): View|RedirectResponse
    {
        $cityModel = City::query()->where('slug', $city)->firstOrFail();
        $hood = $neighborhood !== null
            ? Neighborhood::query()->where('city_id', $cityModel->id)->where('slug', $neighborhood)->firstOrFail()
            : null;
        $kind = $type !== null ? MassageType::query()->where('slug', $type)->firstOrFail() : null;

        if ($hood === null && $kind === null) {
            $queryHood = $request->string('bairro')->toString();
            $queryKind = $request->string('tipo')->toString();

            if ($queryHood !== '' && $queryKind === ''
                && Neighborhood::query()->where('city_id', $cityModel->id)->where('slug', $queryHood)->exists()) {
                return redirect()->route('directory.city.neighborhood', [$cityModel->slug, $queryHood, ...$request->except('bairro')], 301);
            }

            if ($queryKind !== '' && $queryHood === ''
                && MassageType::query()->where('slug', $queryKind)->exists()) {
                return redirect()->route('directory.city.type', [$cityModel->slug, $queryKind, ...$request->except('tipo')], 301);
            }
        }

        return $this->listing($request, $cityModel, $hood, $kind);
    }

    public function sitemap(): Response
    {
        return response($this->seo->sitemap(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        return response($this->seo->robots(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** Busca do topo: leva para a cidade digitada. */
    public function search(Request $request): RedirectResponse
    {
        $term = Str::of($request->string('q')->toString())->squish()->limit(80, '')->toString();
        $visibleCities = DirectoryListing::query()->visible()->distinct()->pluck('city_id')->filter();

        $city = $term === '' ? null : City::query()
            ->whereIn('id', $visibleCities)
            ->where(fn (Builder $q) => $q->where('slug', Str::slug($term))->orWhere('name', 'like', '%'.str_replace(['%', '_'], '', $term).'%'))
            ->orderBy('name')
            ->first();

        return $city !== null
            ? redirect()->route('directory.city', $city->slug)
            : redirect()->route('directory.home')->with('search_miss', $term);
    }

    /**
     * Cidades com anúncio no ar que combinam com o que foi digitado, para a
     * lista de sugestões. Sem acento e sem diferença de maiúscula.
     */
    public function cities(Request $request): JsonResponse
    {
        $term = Str::slug(Str::of($request->string('q')->toString())->squish()->limit(60, '')->toString());

        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $counts = DirectoryListing::query()->visible()
            ->whereNotNull('city_id')
            ->selectRaw('city_id, count(*) as total')
            ->groupBy('city_id')
            ->pluck('total', 'city_id');

        $cities = City::query()
            ->whereIn('id', $counts->keys())
            ->where(fn (Builder $q) => $q->where('slug', 'like', $term.'%')->orWhere('slug', 'like', '%-'.$term.'%'))
            ->orderBy('name')
            ->limit(30)
            ->get()
            // Começa com o termo primeiro, depois as com mais anúncios.
            ->sortBy([
                fn (City $a, City $b) => (int) ! str_starts_with($a->slug, $term) <=> (int) ! str_starts_with($b->slug, $term),
                fn (City $a, City $b) => (int) $counts[$b->id] <=> (int) $counts[$a->id],
            ])
            ->take(8)
            ->map(fn (City $c): array => [
                'name' => $c->name,
                'state' => $c->state,
                'url' => route('directory.city', $c->slug),
                'total' => (int) $counts[$c->id],
            ])
            ->values();

        return response()->json($cities)->header('Cache-Control', 'public, max-age=300');
    }

    public function show(string $slug): View
    {
        $listing = DirectoryListing::query()->visible()->with(['city', 'neighborhood', 'types', 'tenant'])->where('slug', $slug)->firstOrFail();
        $listing->incrementQuietly('views');
        $this->stats->record($listing, ListingStats::VIEWS);

        $prices = $this->listings->priceTable($listing);

        return view('directory.show', [
            'listing' => $listing,
            'schemas' => $this->seo->profileSchemas($listing, $prices),
            'prices' => $prices,
            'hours' => ListingHours::forTenant($listing->tenant_id),
            'reviews' => $listing->reviews()->where('status', DirectoryReview::APPROVED)->latest()->limit(30)->get(),
            'hasWhatsapp' => Phone::whatsapp($listing->tenant->whatsapp) !== null,
        ]);
    }

    /** "Me avise quando ela estiver disponível": manda o link de confirmação. */
    public function alertStore(Request $request, string $slug, AvailabilityAlerts $alerts): RedirectResponse
    {
        $listing = DirectoryListing::query()->visible()->where('slug', $slug)->firstOrFail();
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']], [], ['phone' => 'WhatsApp']);

        $result = $alerts->subscribe($listing, $data['phone']);

        if ($result === 'invalid') {
            return back()->withErrors(['phone' => __('Informe um WhatsApp com DDD, por exemplo (11) 98765-4321.')], 'alert')->withInput();
        }

        return back()->with('alert_status', $result);
    }

    public function alertConfirmForm(string $token): View
    {
        $alert = DirectoryAlert::query()->with('listing')->where('token', $token)->firstOrFail();

        return view('directory.alert', [
            'state' => $alert->confirmed_at !== null ? 'confirmed' : 'confirm',
            'alert' => $alert,
            'listing' => $alert->listing,
        ]);
    }

    public function alertConfirm(string $token, AvailabilityAlerts $alerts): View
    {
        $alert = $alerts->confirm($token);
        abort_if($alert === null, 404);

        return view('directory.alert', ['state' => 'confirmed', 'alert' => $alert, 'listing' => $alert->listing]);
    }

    public function alertStop(string $token): View
    {
        $alert = DirectoryAlert::query()->with('listing')->where('token', $token)->first();

        return view('directory.alert', ['state' => $alert === null ? 'gone' : 'ask', 'alert' => $alert, 'listing' => $alert?->listing]);
    }

    public function alertStopAll(Request $request, string $token, AvailabilityAlerts $alerts): View
    {
        $alert = $alerts->stop($token, $request->boolean('all'));

        return view('directory.alert', ['state' => 'stopped', 'alert' => null, 'listing' => $alert?->listing, 'all' => $request->boolean('all')]);
    }

    /** /ir/agendar/{slug}: conta o clique e manda para o agendamento com UTM. */
    public function book(Request $request, string $slug): RedirectResponse
    {
        $listing = DirectoryListing::query()->visible()->with('tenant')->where('slug', $slug)->firstOrFail();
        $listing->incrementQuietly('booking_clicks');
        $this->stats->record($listing, ListingStats::BOOKING);

        // Idade já confirmada aqui: o site dela não pede a selfie de novo.
        $hop = AgeVerified::verified($request) ? '&av='.rawurlencode(AgeVerified::hopToken()) : '';

        return redirect()->away($listing->tenant->url('/agendar').'?'.$this->utm($listing).$hop, 302);
    }

    /** /ir/whatsapp/{slug}: conta o clique e abre a conversa com a mensagem pronta. */
    public function whatsapp(string $slug): RedirectResponse
    {
        $listing = DirectoryListing::query()->visible()->with('tenant')->where('slug', $slug)->firstOrFail();
        $digits = Phone::whatsapp($listing->tenant->whatsapp);
        abort_if($digits === null, 404);

        $listing->incrementQuietly('whatsapp_clicks');
        $this->stats->record($listing, ListingStats::WHATSAPP);
        $text = 'Olá, '.$listing->title.'! Vi seu anúncio e gostaria de mais informações.';

        return redirect()->away('https://wa.me/'.$digits.'?text='.rawurlencode($text), 302);
    }

    public function reviewForm(string $slug, string $token): View
    {
        $listing = DirectoryListing::query()->visible()->with('city')->where('slug', $slug)->firstOrFail();

        return view('directory.review', [
            'listing' => $listing,
            'token' => $token,
            'allowed' => $this->reviews->reviewableBooking($listing, $token) !== null,
        ]);
    }

    public function reviewStore(Request $request, string $slug, string $token): RedirectResponse
    {
        $listing = DirectoryListing::query()->visible()->where('slug', $slug)->firstOrFail();
        $booking = $this->reviews->reviewableBooking($listing, $token);
        abort_if($booking === null, 403, 'Este link de avaliação não é mais válido.');

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ], [], ['rating' => 'nota', 'comment' => 'comentário']);

        $this->reviews->submit($listing, $booking, (int) $data['rating'], $data['comment'] ?? null);

        return redirect()->route('directory.show', $listing->slug)
            ->with('success', __('Obrigado! Sua avaliação vai aparecer depois da conferência da equipe.'));
    }

    private function listing(Request $request, ?City $city, ?Neighborhood $hood = null, ?MassageType $kind = null): View
    {
        $f = $this->filters($request);

        // Bairro e tipo vindos do endereço limpo valem como filtro.
        if ($hood !== null) {
            $f['bairro'] = $hood->slug;
        }

        if ($kind !== null) {
            $f['tipo'] = $kind->slug;
        }

        $query = DirectoryListing::query()
            ->visible()
            ->with(['city', 'neighborhood', 'types', 'tenant'])
            ->when($city !== null, fn (Builder $q) => $q->where('city_id', $city?->id))
            ->when($city !== null && $f['bairro'] !== '', fn (Builder $q) => $q->whereHas(
                'neighborhood',
                fn (Builder $n) => $n->where('slug', $f['bairro'])->where('city_id', $city?->id),
            ))
            ->when($f['tipo'] !== '', fn (Builder $q) => $q->whereHas('types', fn (Builder $t) => $t->where('slug', $f['tipo'])))
            ->when($f['verificadas'], fn (Builder $q) => $q->whereNotNull('verified_at'))
            ->when($f['disponivel'], fn (Builder $q) => $q->where('available_until', '>', now()))
            ->when($f['video'], fn (Builder $q) => $q->whereNotNull('videos'))
            ->when($f['avaliacoes'], fn (Builder $q) => $q->where('rating_count', '>', 0))
            ->when($f['local'] !== [], fn (Builder $q) => $q->where(function (Builder $w) use ($f): void {
                foreach ($f['local'] as $local) {
                    $w->orWhereJsonContains('service_locations', $local);
                }
            }))
            ->when($f['pagamento'] !== [], fn (Builder $q) => $q->where(function (Builder $w) use ($f): void {
                foreach ($f['pagamento'] as $pay) {
                    $w->orWhereJsonContains('payment_methods', $pay);
                }
            }))
            ->when($f['valor'] !== '', function (Builder $q) use ($f): void {
                [, $min, $max] = DirectoryListing::PRICE_RANGES[$f['valor']];
                $q->whereNotNull('price_from_cents')->where('price_from_cents', '>=', $min)
                    ->when($max !== null, fn (Builder $w) => $w->where('price_from_cents', '<=', $max));
            });

        match ($f['ordem']) {
            'avaliadas' => $query->orderByDesc('rating_avg')->orderByDesc('rating_count'),
            'recentes' => $query->orderByDesc('published_at'),
            'menor' => $query->orderByRaw('price_from_cents is null')->orderBy('price_from_cents'),
            'maior' => $query->orderByDesc('price_from_cents'),
            // Relevância: disponível agora, verificada, mais bem avaliada, mais nova.
            default => $query->orderByRaw('case when boosted_until > ? then 0 else 1 end', [now()])
                ->orderByRaw('case when available_until > ? then 0 else 1 end', [now()])
                ->orderByRaw('case when verified_at is null then 1 else 0 end')
                ->orderByDesc('rating_avg')
                ->orderByDesc('published_at'),
        };

        $listings = $query->orderBy('id')->paginate(DirectoryListing::PER_PAGE)->withQueryString();

        $visibleCities = DirectoryListing::query()->visible()->distinct()->pluck('city_id')->filter();

        $neighborhoods = $city === null ? collect() : Neighborhood::query()
            ->where('city_id', $city->id)
            ->whereIn('id', DirectoryListing::query()->visible()->where('city_id', $city->id)->distinct()->pluck('neighborhood_id')->filter())
            ->orderBy('name')
            ->get();

        $otherCities = City::query()
            ->whereIn('id', $visibleCities)
            ->when($city !== null, fn (Builder $q) => $q->whereKeyNot($city?->id)->orderByRaw('case when state = ? then 0 else 1 end', [$city?->state]))
            ->orderBy('name')
            ->limit(12)
            ->get();

        $activeFilters = count(array_filter([$f['verificadas'], $f['disponivel'], $f['video'], $f['avaliacoes'], $kind === null ? $f['tipo'] : '', $f['valor'], ...$f['local'], ...$f['pagamento']]));
        $indexable = $activeFilters === 0
            && $f['ordem'] === 'relevancia'
            && ! $request->query('page')
            && ($f['bairro'] === '' || $hood !== null)
            && ($f['tipo'] === '' || $kind !== null);

        return view('directory.home', [
            'seo' => $this->pageSeo($city, $hood, $kind, $listings, $indexable),
            'hood' => $hood,
            'kind' => $kind,
            'city' => $city,
            'listings' => $listings,
            'neighborhoods' => $neighborhoods,
            'otherCities' => $otherCities,
            'types' => MassageType::query()->orderBy('sort_order')->orderBy('name')->get(),
            'filters' => $f,
            'stories' => $this->stories($city),
            'activeFilters' => $activeFilters,
        ]);
    }

    /**
     * Título, descrição, texto, perguntas e dados estruturados da página.
     *
     * @param  LengthAwarePaginator<int, DirectoryListing>  $listings
     * @return array<string, mixed>
     */
    private function pageSeo(?City $city, ?Neighborhood $hood, ?MassageType $kind, LengthAwarePaginator $listings, bool $indexable): array
    {
        $about = $this->seo->about($city, $hood, $kind);
        $label = $kind !== null ? 'Massagem '.$kind->name : 'Massagistas';
        $uf = $city?->state;

        if ($city === null) {
            $title = 'Anúncios de massagistas · '.config('app.name');
            $description = 'Encontre profissionais de massagem perto de você: fotos, valores, horários e avaliações.';
            $heading = ['pre' => 'Encontre a sua ', 'em' => 'experiência', 'post' => ''];
            $canonical = route('directory.home');
            $crumbs = [['name' => 'Início', 'url' => $canonical]];
        } elseif ($hood !== null) {
            $title = "{$label} em {$hood->name}, {$city->name} – {$uf} · Anúncios";
            $description = "{$label} em {$hood->name}, {$city->name}: fotos, valores, horários e avaliações. Agende direto com a profissional.";
            $heading = ['pre' => "{$label} em ", 'em' => $hood->name, 'post' => ', '.$city->name];
            $canonical = route('directory.city.neighborhood', [$city->slug, $hood->slug]);
            $crumbs = [['name' => 'Início', 'url' => route('directory.home')], ['name' => $city->name, 'url' => route('directory.city', $city->slug)], ['name' => $hood->name, 'url' => $canonical]];
        } elseif ($kind !== null) {
            $title = "{$label} em {$city->name} – {$uf} · Anúncios";
            $description = "{$label} em {$city->name}: perfis com fotos, valores, horários e avaliações. Agende direto com a profissional.";
            $heading = ['pre' => 'Massagem ', 'em' => $kind->name, 'post' => " em {$city->name}, {$uf}"];
            $canonical = route('directory.city.type', [$city->slug, $kind->slug]);
            $crumbs = [['name' => 'Início', 'url' => route('directory.home')], ['name' => $city->name, 'url' => route('directory.city', $city->slug)], ['name' => $kind->name, 'url' => $canonical]];
        } else {
            $title = "Massagistas em {$city->name} – {$uf} · Anúncios";
            $description = "Profissionais de massagem em {$city->name} – {$uf}: fotos, valores, horários e avaliações. Agende direto com a profissional.";
            $heading = ['pre' => 'Massagistas em ', 'em' => $city->name, 'post' => ", {$uf}"];
            $canonical = route('directory.city', $city->slug);
            $crumbs = [['name' => 'Início', 'url' => route('directory.home')], ['name' => $city->name, 'url' => $canonical]];
        }

        if (app()->getLocale() === 'en') {
            [$title, $description, $heading] = $this->englishSeo($city, $hood, $kind);
        }

        $schemas = $this->seo->cityPageSchemas($listings->items(), $crumbs);

        if ($indexable && $about['count'] > 0) {
            $schemas[] = $this->seo->faqSchema($about);
        }

        return compact('title', 'description', 'heading', 'canonical', 'indexable', 'about', 'schemas');
    }

    /**
     * Título, descrição e chamada em inglês (turistas). O texto longo de
     * SEO e as perguntas frequentes continuam só em português.
     *
     * @return array{0: string, 1: string, 2: array{pre: string, em: string, post: string}}
     */
    private function englishSeo(?City $city, ?Neighborhood $hood, ?MassageType $kind): array
    {
        $what = $kind !== null ? $kind->name.' massage' : 'Massage therapists';
        $uf = $city?->state;

        if ($city === null) {
            return [
                'Massage therapist listings · '.config('app.name'),
                'Find massage therapists near you: photos, prices, hours and reviews.',
                ['pre' => 'Find your ', 'em' => 'experience', 'post' => ''],
            ];
        }

        $where = $hood !== null ? "{$hood->name}, {$city->name}" : "{$city->name}, {$uf}";

        return [
            "{$what} in {$where} · Listings",
            "{$what} in {$where}: photos, prices, hours and reviews. Book directly with the therapist.",
            ['pre' => "{$what} in ", 'em' => $hood->name ?? $city->name, 'post' => $hood !== null ? ', '.$city->name : ", {$uf}"],
        ];
    }

    /**
     * Destaques do topo (os "stories"): quem está disponível agora, as
     * verificadas e as mais bem avaliadas, com foto.
     *
     * @return Collection<int, DirectoryListing>
     */
    private function stories(?City $city): Collection
    {
        return DirectoryListing::query()
            ->visible()
            ->whereNotNull('cover_path')
            ->when($city !== null, fn (Builder $q) => $q->where('city_id', $city?->id))
            ->orderByRaw('case when boosted_until > ? then 0 else 1 end', [now()])
            ->orderByRaw('case when available_until > ? then 0 else 1 end', [now()])
            ->orderByRaw('case when verified_at is null then 1 else 0 end')
            ->orderByDesc('rating_avg')
            ->orderByDesc('published_at')
            ->limit(14)
            ->get();
    }

    /**
     * @return array{bairro: string, tipo: string, verificadas: bool, disponivel: bool, video: bool, avaliacoes: bool, local: list<string>, pagamento: list<string>, valor: string, ordem: string}
     */
    private function filters(Request $request): array
    {
        $list = fn (string $key, array $allowed): array => array_values(array_intersect(
            array_keys($allowed),
            array_map('strval', array_filter((array) $request->query($key, []), 'is_string')),
        ));

        $valor = $request->string('valor')->toString();
        $ordem = $request->string('ordem')->toString();

        return [
            'bairro' => $request->string('bairro')->toString(),
            'tipo' => $request->string('tipo')->toString(),
            'verificadas' => $request->boolean('verificadas'),
            'disponivel' => $request->boolean('disponivel'),
            'video' => $request->boolean('video'),
            'avaliacoes' => $request->boolean('avaliacoes'),
            'local' => $list('local', DirectoryListing::LOCATIONS),
            'pagamento' => $list('pagamento', DirectoryListing::PAYMENTS),
            'valor' => array_key_exists($valor, DirectoryListing::PRICE_RANGES) ? $valor : '',
            'ordem' => in_array($ordem, ['avaliadas', 'recentes', 'menor', 'maior'], true) ? $ordem : 'relevancia',
        ];
    }

    private function utm(DirectoryListing $listing): string
    {
        return http_build_query([
            'utm_source' => 'diretorio',
            'utm_medium' => 'anuncio',
            'utm_campaign' => $listing->slug,
        ]);
    }
}
