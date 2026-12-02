<?php

namespace App\Http\Controllers\Directory;

use App\Domains\Directory\DirectoryListings;
use App\Domains\Directory\DirectoryReviews;
use App\Domains\Directory\ListingHours;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\DirectoryListing;
use App\Models\DirectoryReview;
use App\Models\MassageType;
use App\Models\Neighborhood;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function city(Request $request, string $city): View
    {
        return $this->listing($request, City::query()->where('slug', $city)->firstOrFail());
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

    public function show(string $slug): View
    {
        $listing = DirectoryListing::query()->visible()->with(['city', 'neighborhood', 'types', 'tenant'])->where('slug', $slug)->firstOrFail();
        $listing->incrementQuietly('views');

        return view('directory.show', [
            'listing' => $listing,
            'prices' => $this->listings->priceTable($listing),
            'hours' => ListingHours::forTenant($listing->tenant_id),
            'reviews' => $listing->reviews()->where('status', DirectoryReview::APPROVED)->latest()->limit(30)->get(),
            'hasWhatsapp' => Phone::whatsapp($listing->tenant->whatsapp) !== null,
        ]);
    }

    /** /ir/agendar/{slug}: conta o clique e manda para o agendamento com UTM. */
    public function book(string $slug): RedirectResponse
    {
        $listing = DirectoryListing::query()->visible()->with('tenant')->where('slug', $slug)->firstOrFail();
        $listing->incrementQuietly('booking_clicks');

        return redirect()->away($listing->tenant->url('/agendar').'?'.$this->utm($listing), 302);
    }

    /** /ir/whatsapp/{slug}: conta o clique e abre a conversa com a mensagem pronta. */
    public function whatsapp(string $slug): RedirectResponse
    {
        $listing = DirectoryListing::query()->visible()->with('tenant')->where('slug', $slug)->firstOrFail();
        $digits = Phone::whatsapp($listing->tenant->whatsapp);
        abort_if($digits === null, 404);

        $listing->incrementQuietly('whatsapp_clicks');
        $text = 'Olá, '.$listing->title.'! Vi seu anúncio no diretório e gostaria de mais informações.';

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
            ->with('success', 'Obrigado! Sua avaliação vai aparecer depois da conferência da equipe.');
    }

    private function listing(Request $request, ?City $city): View
    {
        $f = $this->filters($request);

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
            default => $query->orderByRaw('case when available_until > ? then 0 else 1 end', [now()])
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

        return view('directory.home', [
            'city' => $city,
            'listings' => $listings,
            'neighborhoods' => $neighborhoods,
            'otherCities' => $otherCities,
            'types' => MassageType::query()->orderBy('sort_order')->orderBy('name')->get(),
            'filters' => $f,
            'stories' => $this->stories($city),
            'activeFilters' => count(array_filter([$f['verificadas'], $f['disponivel'], $f['video'], $f['avaliacoes'], $f['tipo'], $f['valor'], ...$f['local'], ...$f['pagamento']])),
        ]);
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
