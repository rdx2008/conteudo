<?php

use App\Domains\Directory\DirectoryListings;
use App\Domains\Domains\CustomDomains;
use App\Domains\Domains\DnsLookup;
use App\Domains\Domains\TraefikRoutes;
use App\Domains\Platform\TenantLifecycle;
use App\Enums\DomainStatus;
use App\Enums\DomainType;
use App\Enums\ListingStatus;
use App\Enums\Module;
use App\Models\City;
use App\Models\DirectoryListing;
use App\Models\MassageType;
use App\Models\Plan;
use App\Models\TenantDomain;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantResolver;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
| Fase 7: domínio próprio (P8) e diretório da rede (P9).
*/

/** DNS falso: o teste diz o que cada host responde. */
function fakeDns(array $txt = [], array $cname = [], array $a = []): void
{
    app()->instance(DnsLookup::class, new class($txt, $cname, $a) extends DnsLookup
    {
        public function __construct(private array $txtRecords, private array $cnameRecords, private array $aRecords) {}

        public function txt(string $host): array
        {
            return $this->txtRecords[$host] ?? [];
        }

        public function cname(string $host): array
        {
            return $this->cnameRecords[$host] ?? [];
        }

        public function a(string $host): array
        {
            return $this->aRecords[$host] ?? [];
        }
    });
}

beforeEach(function () {
    $this->plan = Plan::factory()->withModules([Module::Scheduling, Module::Bio, Module::Directory])->create();
    $this->tenant = TenantFactory::provisioned(plan: $this->plan, slug: 'ana');
    config([
        'platform.custom_domains.cname_target' => 'sites.plataforma.test',
        'platform.custom_domains.a_record' => '203.0.113.10',
    ]);
});

/* ── Domínio próprio ──────────────────────────────────── */

it('cadastra o domínio aguardando DNS, com token de verificação', function () {
    $this->actingAs($this->tenant->owner)
        ->post(tenantUrl($this->tenant, 'painel/dominio'), ['host' => 'https://WWW.AnaTerapias.com.br/'])
        ->assertSessionHas('success');

    $domain = TenantDomain::query()->where('type', DomainType::Custom)->sole();

    expect($domain->host)->toBe('www.anaterapias.com.br')
        ->and($domain->status)->toBe(DomainStatus::AwaitingDns)
        ->and($domain->verified_at)->toBeNull()
        ->and(strlen((string) $domain->verification_token))->toBe(32);

    // Ainda não responde pelo site.
    expect(app(TenantResolver::class)->resolve('www.anaterapias.com.br'))->toBeNull();
});

it('recusa domínio inválido, da plataforma ou já cadastrado', function () {
    $url = tenantUrl($this->tenant, 'painel/dominio');
    $owner = $this->tenant->owner;

    $this->actingAs($owner)->post($url, ['host' => 'sem-ponto'])->assertSessionHasErrors('host');
    $this->actingAs($owner)->post($url, ['host' => 'bia.'.config('platform.domain')])->assertSessionHasErrors('host');
    $this->actingAs($owner)->post($url, ['host' => config('platform.hosts.directory')])->assertSessionHasErrors('host');

    $this->actingAs($owner)->post($url, ['host' => 'ana.com.br'])->assertSessionHas('success');
    $this->actingAs($owner)->post($url, ['host' => 'ana.com.br'])->assertSessionHasErrors('host');
});

it('registra o pedido de registro pela agência', function () {
    // O RDAP diz que o domínio está livre.
    Http::fake(['rdap.registro.br/*' => Http::response([], 404)]);

    $this->actingAs($this->tenant->owner)
        ->post(tenantUrl($this->tenant, 'painel/dominio'), ['host' => 'ananova.com.br', 'register' => true]);

    expect(TenantDomain::query()->where('host', 'ananova.com.br')->value('status'))->toBe(DomainStatus::Requested);
});

it('verifica pelo DNS, grava a rota do Traefik e passa a abrir o site', function () {
    $dir = sys_get_temp_dir().'/traefik-'.uniqid();
    mkdir($dir);
    config(['platform.custom_domains.traefik_dir' => $dir]);

    $domain = app(CustomDomains::class)->add($this->tenant, 'www.anaterapias.com.br', false);
    fakeDns(
        txt: ['_mbp-verify.www.anaterapias.com.br' => [$domain->verification_token]],
        cname: ['www.anaterapias.com.br' => ['sites.plataforma.test']],
    );

    $this->actingAs($this->tenant->owner)
        ->post(tenantUrl($this->tenant, 'painel/dominio/'.$domain->id.'/verificar'))
        ->assertSessionHas('success');

    $domain->refresh();
    expect($domain->status)->toBe(DomainStatus::Active)
        ->and($domain->verified_at)->not->toBeNull()
        ->and($domain->registered_at)->not->toBeNull();

    $yaml = (string) file_get_contents($dir.'/'.TraefikRoutes::FILE);
    expect($yaml)->toContain('Host(`www.anaterapias.com.br`)')
        ->toContain('certResolver: letsencrypt')
        ->toContain('service: tenant-sites@docker');

    // O site responde pelo domínio próprio.
    $this->get('http://www.anaterapias.com.br/')->assertOk()->assertSee('Desperte seus');

    // Remover tira a rota.
    $this->actingAs($this->tenant->owner)->delete(tenantUrl($this->tenant, 'painel/dominio/'.$domain->id));
    expect((string) file_get_contents($dir.'/'.TraefikRoutes::FILE))->not->toContain('anaterapias');
});

it('aceita registro A no lugar do CNAME e explica o que falta', function () {
    $domain = app(CustomDomains::class)->add($this->tenant, 'anaterapias.com.br', false);

    fakeDns(txt: ['_mbp-verify.anaterapias.com.br' => [$domain->verification_token]]);
    expect(app(CustomDomains::class)->verify($domain))->toBeFalse()
        ->and($domain->refresh()->last_error)->toContain('não aponta');

    fakeDns(txt: [], a: ['anaterapias.com.br' => ['203.0.113.10']]);
    expect(app(CustomDomains::class)->verify($domain))->toBeFalse()
        ->and($domain->refresh()->last_error)->toContain('TXT');

    fakeDns(txt: ['_mbp-verify.anaterapias.com.br' => [$domain->verification_token]], a: ['anaterapias.com.br' => ['203.0.113.10']]);
    expect(app(CustomDomains::class)->verify($domain))->toBeTrue();
});

it('usa o domínio verificado como endereço principal e volta para o da plataforma', function () {
    $domain = app(CustomDomains::class)->add($this->tenant, 'anaterapias.com.br', false);

    $this->actingAs($this->tenant->owner)
        ->post(tenantUrl($this->tenant, 'painel/dominio/'.$domain->id.'/principal'))
        ->assertSessionHasErrors('domain');

    $domain->forceFill(['verified_at' => now(), 'status' => DomainStatus::Active])->save();

    $this->actingAs($this->tenant->owner)->post(tenantUrl($this->tenant, 'painel/dominio/'.$domain->id.'/principal'));
    expect($this->tenant->refresh()->url('/agendar'))->toContain('anaterapias.com.br/agendar');

    $this->actingAs($this->tenant->owner)->post(tenantUrl($this->tenant, 'painel/dominio/plataforma'));
    expect($this->tenant->refresh()->url('/'))->toContain('ana.'.config('platform.domain'));
});

it('não deixa uma profissional mexer no domínio de outra', function () {
    $domain = app(CustomDomains::class)->add($this->tenant, 'anaterapias.com.br', false);
    $other = TenantFactory::provisioned(plan: $this->plan, slug: 'bia');

    $this->actingAs($other->owner)->delete(tenantUrl($other, 'painel/dominio/'.$domain->id))->assertNotFound();
    expect(TenantDomain::query()->whereKey($domain->id)->exists())->toBeTrue();
});

it('consulta o vencimento pelo RDAP depois de 11 meses e marca quem vence em 30 dias', function () {
    $domain = app(CustomDomains::class)->add($this->tenant, 'www.anaterapias.com.br', false);
    $domain->forceFill([
        'verified_at' => now(),
        'registered_at' => CarbonImmutable::now()->subMonths(11)->subDay(),
        'status' => DomainStatus::Active,
    ])->save();

    Http::fake([
        'rdap.registro.br/domain/anaterapias.com.br' => Http::response([
            'events' => [['eventAction' => 'registration', 'eventDate' => '2025-12-20T00:00:00Z'], ['eventAction' => 'expiration', 'eventDate' => CarbonImmutable::now()->addDays(20)->toIso8601String()]],
        ]),
    ]);

    $this->artisan('domains:daily')->assertSuccessful();

    expect($domain->refresh()->status)->toBe(DomainStatus::Expiring)
        ->and($domain->expires_at?->isFuture())->toBeTrue();
});

/* ── Diretório ────────────────────────────────────────── */

/** Anúncio publicado da profissional, com capa e cidade. */
function publishedListing($tenant, array $types = ['Tântrica']): DirectoryListing
{
    Storage::fake('public');
    app(CurrentTenant::class)->set($tenant);
    $service = app(DirectoryListings::class);
    $listing = $service->forTenant($tenant);
    $service->save($listing, [
        'title' => $tenant->name.' Massagens',
        'description' => 'Atendimento discreto.',
        'city' => 'são paulo',
        'state' => 'sp',
        'neighborhood' => 'Moema',
        'types' => MassageType::query()->whereIn('name', $types)->pluck('id')->all(),
    ]);
    $service->setCover($listing, UploadedFile::fake()->image('capa.jpg', 800, 1000));
    $service->approve($listing);
    app(CurrentTenant::class)->set(null);

    return $listing->refresh();
}

it('só publica com capa e cidade, e com moderação o anúncio espera a agência', function () {
    config(['platform.directory_moderation' => true]);
    Storage::fake('public');
    $owner = $this->tenant->owner;

    $this->actingAs($owner)->post(tenantUrl($this->tenant, 'painel/anuncio/publicar'))->assertSessionHasErrors('listing');

    $this->actingAs($owner)->put(tenantUrl($this->tenant, 'painel/anuncio'), [
        'title' => 'Ana Massagens', 'city' => 'São Paulo', 'state' => 'SP', 'neighborhood' => 'Moema',
        'types' => [MassageType::query()->where('name', 'Nuru')->value('id')],
    ])->assertSessionHas('success');
    $this->actingAs($owner)->post(tenantUrl($this->tenant, 'painel/anuncio/capa'), ['file' => UploadedFile::fake()->image('c.jpg')])->assertSessionHas('success');
    $this->actingAs($owner)->post(tenantUrl($this->tenant, 'painel/anuncio/publicar'))->assertSessionHas('success');

    $listing = DirectoryListing::query()->withoutGlobalScope(TenantScope::class)->sole();
    expect($listing->status)->toBe(ListingStatus::Pending);
    $this->get(hostUrl('directory'))->assertOk()->assertDontSee('Ana Massagens');

    app(DirectoryListings::class)->approve($listing);
    $this->get(hostUrl('directory'))->assertSee('Ana Massagens')->assertSee('Moema, São Paulo');
});

it('com moderação, texto ou foto nova em anúncio aprovado volta para análise', function () {
    config(['platform.directory_moderation' => true]);
    $listing = publishedListing($this->tenant);
    expect($listing->status)->toBe(ListingStatus::Published);

    app(CurrentTenant::class)->set($this->tenant);
    $service = app(DirectoryListings::class);

    // Só ligar "disponível" não mexe no conteúdo: segue publicado.
    $service->setAvailable($listing, true);
    expect($listing->refresh()->status)->toBe(ListingStatus::Published);

    $service->addPhoto($listing, UploadedFile::fake()->image('nova.jpg'));
    expect($listing->refresh()->status)->toBe(ListingStatus::Pending);

    $service->approve($listing);
    $service->save($listing->refresh(), ['title' => 'Outro título', 'city' => 'São Paulo', 'state' => 'SP']);
    expect($listing->refresh()->status)->toBe(ListingStatus::Pending);
    app(CurrentTenant::class)->set(null);
});

it('sugere cidades com anúncio enquanto digita, sem acento e sem maiúscula', function () {
    publishedListing($this->tenant);
    $bia = TenantFactory::provisioned(plan: $this->plan, slug: 'bia');
    $listing = publishedListing($bia);
    $listing->city()->associate(City::findOrCreateByName('Curitiba', 'PR'))->save();
    City::findOrCreateByName('Santos', 'SP'); // sem anúncio: não aparece

    $this->getJson(hostUrl('directory', 'cidades?q=SAO'))->assertOk()
        ->assertExactJson([['name' => 'São Paulo', 'state' => 'SP', 'url' => hostUrl('directory', 'sao-paulo-sp'), 'total' => 1]]);
    $this->getJson(hostUrl('directory', 'cidades?q=paulo'))->assertJsonPath('0.name', 'São Paulo');
    $this->getJson(hostUrl('directory', 'cidades?q=cur'))->assertJsonPath('0.name', 'Curitiba');
    $this->getJson(hostUrl('directory', 'cidades?q=santos'))->assertExactJson([]);
    $this->getJson(hostUrl('directory', 'cidades?q=s'))->assertExactJson([]);
});

it('na home não repete a busca no topo nem mostra a trilha; nas subpáginas mostra', function () {
    publishedListing($this->tenant);

    $this->get(hostUrl('directory'))->assertOk()
        ->assertSee('id="busca-hero"', false)
        ->assertDontSee('id="busca"', false)
        ->assertDontSee('class="crumbs"', false);

    $this->get(hostUrl('directory', 'sao-paulo-sp'))->assertOk()
        ->assertSee('id="busca"', false)
        ->assertSee('class="crumbs"', false);
});

it('filtra por cidade e tipo e pagina de 24 em 24', function () {
    publishedListing($this->tenant, ['Tântrica']);
    $bia = TenantFactory::provisioned(plan: $this->plan, slug: 'bia');
    $listing = publishedListing($bia, ['Nuru']);
    $listing->city()->associate(City::findOrCreateByName('Curitiba', 'PR'))->save();

    $this->get(hostUrl('directory', '?tipo=nuru'))->assertSee('Bia Massagens')->assertDontSee('Ana Massagens');
    // Endereço antigo (?cidade=) vira a página da cidade.
    $this->get(hostUrl('directory', '?cidade=sao-paulo-sp&bairro=moema'))->assertRedirect(hostUrl('directory', 'sao-paulo-sp?bairro=moema'));
    $this->get(hostUrl('directory', 'sao-paulo-sp'))->assertSee('Ana Massagens')->assertDontSee('Bia Massagens');
    $this->get(hostUrl('directory', 'sao-paulo-sp?bairro=moema'))->assertRedirect(hostUrl('directory', 'sao-paulo-sp/moema'));
    $this->get(hostUrl('directory', 'sao-paulo-sp/moema'))->assertSee('Ana Massagens');

    expect(DirectoryListing::PER_PAGE)->toBe(24);
});

it('conta a visita e o clique em Agendar, que leva ao site com UTM', function () {
    $listing = publishedListing($this->tenant);

    $this->get(hostUrl('directory', 'anuncio/'.$listing->slug))->assertOk()->assertSee('Atendimento discreto.');
    // Com a idade já confirmada nos anúncios, leva junto o token para o
    // site dela não pedir a selfie de novo.
    $location = $this->get(hostUrl('directory', 'ir/agendar/'.$listing->slug))->assertRedirect()->headers->get('Location');
    expect($location)->toStartWith($this->tenant->url('/agendar').'?utm_source=diretorio&utm_medium=anuncio&utm_campaign='.$listing->slug.'&av=');

    $listing->refresh();
    expect($listing->views)->toBe(1)->and($listing->booking_clicks)->toBe(1);
});

it('oculta na suspensão e volta sozinho na reativação, mas não o despublicado', function () {
    $listing = publishedListing($this->tenant);
    $lifecycle = app(TenantLifecycle::class);

    $lifecycle->suspend($this->tenant, 'teste');
    $this->get(hostUrl('directory', 'anuncio/'.$listing->slug))->assertNotFound();
    expect($listing->refresh()->auto_hidden)->toBeTrue();

    $lifecycle->activate($this->tenant->refresh(), 'pagou');
    $this->get(hostUrl('directory', 'anuncio/'.$listing->slug))->assertOk();

    app(DirectoryListings::class)->unpublish($listing);
    $lifecycle->suspend($this->tenant->refresh(), 'teste');
    $lifecycle->activate($this->tenant->refresh(), 'pagou');
    $this->get(hostUrl('directory', 'anuncio/'.$listing->slug))->assertNotFound();
});

it('tira do portal quem perdeu o módulo de diretório', function () {
    $listing = publishedListing($this->tenant);

    $this->tenant->plan->forceFill(['module_list' => [Module::Scheduling->value, Module::Bio->value]])->save();
    $this->tenant->refresh()->refreshModuleCache();

    $this->get(hostUrl('directory', 'anuncio/'.$listing->slug))->assertNotFound();
});

it('abre as telas de anúncios, domínios e tipos no admin', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);
    publishedListing($this->tenant);
    app(CustomDomains::class)->add($this->tenant, 'anaterapias.com.br', true);

    $this->actingAs($admin)->get(hostUrl('admin', 'directory-listings'))->assertOk()->assertSee('Ana Massagens');
    $this->actingAs($admin)->get(hostUrl('admin', 'tenant-domains'))->assertOk()->assertSee('anaterapias.com.br');
    $this->actingAs($admin)->get(hostUrl('admin', 'massage-types'))->assertOk()->assertSee('Tântrica');
});
