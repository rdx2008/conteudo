<?php

use App\Domains\Directory\DirectoryListings;
use App\Domains\Directory\Geocoder;
use App\Enums\Module;
use App\Jobs\GeocodePlace;
use App\Models\City;
use App\Models\DirectoryListing;
use App\Models\Neighborhood;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Database\Factories\TenantFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
| "Perto de mim": mapa dos anúncios. Só aparece quem ligou a opção, e
| sempre no centro do bairro (ou da cidade), nunca no endereço.
*/

beforeEach(function () {
    Storage::fake('public');
    Queue::fake();
    $this->plan = Plan::factory()->withModules([Module::Scheduling, Module::Directory])->create();
});

function mapListing(string $slug, string $hood, bool $onMap): DirectoryListing
{
    $tenant = TenantFactory::provisioned(plan: test()->plan, slug: $slug);
    app(CurrentTenant::class)->set($tenant);
    $service = app(DirectoryListings::class);
    $listing = $service->forTenant($tenant);
    $service->save($listing, ['title' => ucfirst($slug).' Massagens', 'city' => 'Sorocaba', 'state' => 'SP', 'neighborhood' => $hood]);
    $service->approve($listing);
    $service->setShowOnMap($listing, $onMap);
    app(CurrentTenant::class)->set(null);

    return $listing->refresh();
}

function placeCoords(): void
{
    City::query()->where('slug', 'sorocaba-sp')->update(['lat' => -23.5003, 'lng' => -47.4583]);
    Neighborhood::query()->where('slug', 'campolim')->update(['lat' => -23.532577, 'lng' => -47.468739]);
}

it('mostra só quem escolheu aparecer, no centro do bairro', function () {
    mapListing('ana', 'Campolim', true);
    mapListing('bia', 'Campolim', false);
    placeCoords();

    $html = $this->get(hostUrl('directory', 'perto-de-mim'))->assertOk()
        ->assertSee('Ana Massagens')
        ->assertDontSee('Bia Massagens')
        ->assertSee('Não salvamos a sua localização')
        ->getContent();

    preg_match('#<script type="application/json" id="mapa-dados">(.*?)</script>#s', $html, $m);
    $places = json_decode($m[1], true);

    expect($places)->toHaveCount(1)
        ->and($places[0]['name'])->toBe('Campolim')
        ->and($places[0]['lat'])->toBe(-23.5326) // arredondado, centro do bairro
        ->and($places[0]['items'])->toHaveCount(1);
});

it('sem coordenada do bairro, usa o centro da cidade', function () {
    mapListing('ana', 'Bairro Novo', true);
    City::query()->where('slug', 'sorocaba-sp')->update(['lat' => -23.5003, 'lng' => -47.4583]);

    $this->get(hostUrl('directory', 'perto-de-mim'))->assertOk()->assertSee('Centro de Sorocaba');
});

it('busca as coordenadas do bairro novo em segundo plano', function () {
    mapListing('ana', 'Campolim', true);

    Queue::assertPushed(GeocodePlace::class);
});

it('a profissional liga e desliga pelo painel', function () {
    $listing = mapListing('ana', 'Campolim', false);
    $tenant = Tenant::query()->findOrFail($listing->tenant_id);
    $owner = User::factory()->create();
    $tenant->members()->attach($owner->id, ['role' => 'owner']);

    $this->actingAs($owner)->post(tenantUrl($tenant, 'painel/anuncio/mapa'), ['on' => true])->assertRedirect();
    expect($listing->refresh()->show_on_map)->toBeTrue();

    $this->actingAs($owner)->post(tenantUrl($tenant, 'painel/anuncio/mapa'), ['on' => false]);
    expect($listing->refresh()->show_on_map)->toBeFalse();
});

it('descarta bairro homônimo encontrado longe da cidade', function () {
    $city = City::findOrCreateByName('Sorocaba', 'SP');
    $city->forceFill(['lat' => -23.5003, 'lng' => -47.4583, 'geocoded_at' => now()])->save();
    $hood = Neighborhood::findOrCreateByName($city, 'Centro');

    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['lat' => '-22.9068', 'lon' => '-43.1729']])]); // Rio de Janeiro
    app(Geocoder::class)->neighborhood($hood->load('city'));

    expect($hood->refresh()->lat)->toBeNull()->and($hood->geocoded_at)->not->toBeNull();
});

it('guarda o centro do bairro quando o endereço público é encontrado', function () {
    $city = City::findOrCreateByName('Sorocaba', 'SP');
    $city->forceFill(['lat' => -23.5003, 'lng' => -47.4583, 'geocoded_at' => now()])->save();
    $hood = Neighborhood::findOrCreateByName($city, 'Campolim');

    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['lat' => '-23.5325766', 'lon' => '-47.4687387']])]);
    app(Geocoder::class)->neighborhood($hood->load('city'));

    expect($hood->refresh()->lat)->toBe(-23.532577);
    Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), 'Campolim, Sorocaba, SP'));
});
