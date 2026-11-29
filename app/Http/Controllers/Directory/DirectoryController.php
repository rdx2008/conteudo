<?php

namespace App\Http\Controllers\Directory;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\DirectoryListing;
use App\Models\MassageType;
use App\Models\Neighborhood;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Portal público do diretório da rede (escopo P9): lista com filtros,
 * perfil do anúncio e o "Agendar" que conta clique e leva ao site.
 */
final class DirectoryController extends Controller
{
    public function index(Request $request): View
    {
        $citySlug = $request->string('cidade')->toString();
        $neighborhoodSlug = $request->string('bairro')->toString();
        $typeSlug = $request->string('tipo')->toString();

        $city = $citySlug !== '' ? City::query()->where('slug', $citySlug)->first() : null;

        $listings = DirectoryListing::query()
            ->visible()
            ->with(['city', 'neighborhood', 'types'])
            ->when($city !== null, fn (Builder $q) => $q->where('city_id', $city?->id))
            ->when($city !== null && $neighborhoodSlug !== '', fn (Builder $q) => $q->whereHas(
                'neighborhood',
                fn (Builder $n) => $n->where('slug', $neighborhoodSlug)->where('city_id', $city?->id),
            ))
            ->when($typeSlug !== '', fn (Builder $q) => $q->whereHas('types', fn (Builder $t) => $t->where('slug', $typeSlug)))
            ->orderByDesc('published_at')
            ->paginate(DirectoryListing::PER_PAGE)
            ->withQueryString();

        // Só cidades que têm anúncio no ar, para o filtro não levar a página vazia.
        $cityIds = DirectoryListing::query()->visible()->distinct()->pluck('city_id')->filter();

        return view('directory.home', [
            'listings' => $listings,
            'cities' => City::query()->whereIn('id', $cityIds)->orderBy('name')->get(),
            'neighborhoods' => $city !== null ? Neighborhood::query()->where('city_id', $city->id)->orderBy('name')->get() : collect(),
            'types' => MassageType::query()->orderBy('sort_order')->orderBy('name')->get(),
            'filters' => ['cidade' => $citySlug, 'bairro' => $neighborhoodSlug, 'tipo' => $typeSlug],
        ]);
    }

    public function show(string $slug): View
    {
        $listing = DirectoryListing::query()->visible()->with(['city', 'neighborhood', 'types', 'tenant'])->where('slug', $slug)->firstOrFail();
        $listing->incrementQuietly('views');

        return view('directory.show', ['listing' => $listing]);
    }

    /** /ir/agendar/{slug}: conta o clique e manda para o agendamento com UTM. */
    public function book(string $slug): RedirectResponse
    {
        $listing = DirectoryListing::query()->visible()->with('tenant')->where('slug', $slug)->firstOrFail();
        $listing->incrementQuietly('booking_clicks');

        $query = http_build_query([
            'utm_source' => 'diretorio',
            'utm_medium' => 'anuncio',
            'utm_campaign' => $listing->slug,
        ]);

        return redirect()->away($listing->tenant->url('/agendar').'?'.$query, 302);
    }
}
