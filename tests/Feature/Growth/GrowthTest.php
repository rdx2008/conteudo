<?php

use App\Domains\Directory\DirectoryListings;
use App\Domains\Growth\Boosts;
use App\Domains\Growth\ListingStats;
use App\Domains\Growth\Verifications;
use App\Domains\Platform\Billing\BillingCycle;
use App\Domains\Platform\Billing\PlatformBilling;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\InvoiceStatus;
use App\Enums\Module;
use App\Enums\PaymentStatus;
use App\Enums\TenantStatus;
use App\Models\Booking;
use App\Models\BoostPlan;
use App\Models\Customer;
use App\Models\DirectoryListing;
use App\Models\DirectoryReview;
use App\Models\ListingBoost;
use App\Models\ListingVerification;
use App\Models\MassageType;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Fase 10 (crescimento): destaque pago, estatísticas do anúncio, SEO do
| diretório e verificação de perfil.
*/

beforeEach(function () {
    Storage::fake('public');
    Storage::fake(ListingVerification::DISK);
    $this->plan = Plan::factory()->withModules([Module::Scheduling, Module::Bio, Module::Directory])->create(['is_active' => true]);
    $this->tenant = TenantFactory::provisioned(plan: $this->plan, slug: 'ana');
    $this->boostPlan = BoostPlan::query()->where('days', 7)->firstOrFail();
});

/** Anúncio publicado de uma profissional, sem tenant atual no fim. */
function growthListing(Tenant $tenant, array $overrides = []): DirectoryListing
{
    app(CurrentTenant::class)->set($tenant);
    $service = app(DirectoryListings::class);
    $listing = $service->forTenant($tenant);
    $service->save($listing, array_merge([
        'title' => $tenant->name.' Massagens',
        'description' => 'Atendimento com hora marcada.',
        'city' => 'Sorocaba',
        'state' => 'SP',
        'neighborhood' => 'Centro',
        'types' => MassageType::query()->where('name', 'Nuru')->pluck('id')->map(fn ($i): int => (int) $i)->all(),
        'prices' => [['label' => 'Relaxante · 1 hora', 'cents' => 18000]],
    ], $overrides));
    $service->setCover($listing, UploadedFile::fake()->image('capa.jpg', 600, 800));
    $service->approve($listing);
    app(CurrentTenant::class)->set(null);

    return $listing->refresh();
}

describe('destaque pago', function () {
    it('gera a fatura do destaque e reaproveita a que está aberta', function () {
        $listing = growthListing($this->tenant);

        $invoice = app(Boosts::class)->purchase($listing, $this->boostPlan);

        expect($invoice->kind)->toBe(PlatformInvoice::BOOST)
            ->and($invoice->total_cents)->toBe($this->boostPlan->price_cents)
            ->and($invoice->status)->toBe(InvoiceStatus::Open)
            ->and($invoice->items()->first()->description)->toContain('7 dias');
        expect(ListingBoost::query()->withoutGlobalScope(TenantScope::class)->sole()->status)->toBe(ListingBoost::PENDING);

        $again = app(Boosts::class)->purchase($listing, $this->boostPlan);
        expect($again->id)->toBe($invoice->id)
            ->and(ListingBoost::query()->withoutGlobalScope(TenantScope::class)->count())->toBe(1);
    });

    it('só vende destaque para anúncio publicado', function () {
        app(CurrentTenant::class)->set($this->tenant);
        $draft = app(DirectoryListings::class)->forTenant($this->tenant);
        app(CurrentTenant::class)->set(null);

        app(Boosts::class)->purchase($draft, $this->boostPlan);
    })->throws(ValidationException::class);

    it('pagar liga o destaque sem mexer na assinatura', function () {
        $this->travelTo(now()->startOfSecond());
        $nextCharge = $this->tenant->refresh()->next_charge_date?->toDateString();
        $listing = growthListing($this->tenant);
        $invoice = app(Boosts::class)->purchase($listing, $this->boostPlan);

        app(PlatformBilling::class)->markPaid($invoice, reason: 'Destaque pago');

        $boost = ListingBoost::query()->withoutGlobalScope(TenantScope::class)->sole();
        expect($invoice->refresh()->status)->toBe(InvoiceStatus::Paid)
            ->and($boost->status)->toBe(ListingBoost::ACTIVE)
            ->and($listing->refresh()->isBoosted())->toBeTrue()
            ->and($listing->boosted_until?->equalTo(now()->addDays(7)))->toBeTrue()
            // Assinatura intacta: mesma data de cobrança e mesmo status.
            ->and($this->tenant->refresh()->next_charge_date?->toDateString())->toBe($nextCharge);

        // Pagar de novo (webhook repetido) não soma de novo.
        app(PlatformBilling::class)->markPaid($invoice);
        expect($listing->refresh()->boosted_until?->equalTo(now()->addDays(7)))->toBeTrue();
    });

    it('destaques seguidos se somam e o vencido sai sozinho', function () {
        $this->travelTo(now()->startOfSecond());
        $listing = growthListing($this->tenant);
        $boosts = app(Boosts::class);

        $boosts->activate($boosts->purchase($listing, $this->boostPlan));
        $other = BoostPlan::query()->where('days', 15)->firstOrFail();
        $boosts->activate($boosts->purchase($listing, $other));

        expect($listing->refresh()->boosted_until?->equalTo(now()->addDays(22)))->toBeTrue();

        $this->travel(8)->days();
        expect($boosts->expire())->toBe(1)
            ->and($listing->refresh()->isBoosted())->toBeTrue();

        $this->travel(15)->days();
        expect($boosts->expire())->toBe(1)
            ->and($listing->refresh()->boosted_until)->toBeNull();
    });

    it('o ciclo de cobrança ignora fatura de destaque em aberto', function () {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', config('platform.default_timezone')));
        $listing = growthListing($this->tenant);
        $invoice = app(Boosts::class)->purchase($listing, $this->boostPlan);
        $this->tenant->forceFill(['status' => TenantStatus::Active])->save();

        app(BillingCycle::class)->run(CarbonImmutable::parse('2026-12-20'));

        expect($invoice->refresh()->status)->toBe(InvoiceStatus::Open)
            ->and($this->tenant->refresh()->status)->toBe(TenantStatus::Active);
    });

    it('a profissional contrata pelo painel e vai para a página de pagamento', function () {
        $listing = growthListing($this->tenant);

        $response = $this->actingAs($this->tenant->owner)
            ->post(tenantUrl($this->tenant, 'painel/anuncio/destaque'), ['plan' => $this->boostPlan->id]);

        $invoice = PlatformInvoice::query()->where('kind', PlatformInvoice::BOOST)->sole();
        $response->assertRedirect($invoice->payUrl());
        $this->get($invoice->payUrl())->assertOk()->assertSee('Destaque no diretório');

        $this->actingAs($this->tenant->owner)->get(tenantUrl($this->tenant, 'painel/anuncio'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('boost.canBuy', true)
                ->where('boost.active', false)
                ->where('boost.pendingPayUrl', $invoice->payUrl())
                ->has('boost.plans', 3));
        expect($listing->refresh()->isBoosted())->toBeFalse();
    });

    it('o anúncio em destaque aparece primeiro, com selo', function () {
        $first = growthListing($this->tenant);
        $bia = TenantFactory::provisioned(plan: $this->plan, slug: 'bia');
        $second = growthListing($bia);
        // A Ana é mais antiga; sem destaque ela vem primeiro por empate.
        $this->get(hostUrl('directory', 'sorocaba-sp'))->assertDontSee('✦ Destaque');

        app(Boosts::class)->grantCourtesy($second, 5);

        $this->get(hostUrl('directory', 'sorocaba-sp'))
            ->assertSee('✦ Destaque')
            ->assertSeeInOrder([$second->title, $first->title]);
        $this->get(hostUrl('directory', 'anuncio/'.$second->slug))->assertSee('✦ Destaque');
    });

    it('a agência dá destaque de cortesia', function () {
        $listing = growthListing($this->tenant);

        $boost = app(Boosts::class)->grantCourtesy($listing, 10);

        expect($boost->source)->toBe('courtesy')
            ->and($boost->price_cents)->toBe(0)
            ->and($listing->refresh()->isBoosted())->toBeTrue()
            ->and(PlatformInvoice::query()->where('kind', PlatformInvoice::BOOST)->count())->toBe(0);
    });
});

describe('estatísticas', function () {
    it('conta visita e cliques de gente, e ignora robô', function () {
        $listing = growthListing($this->tenant);
        $human = ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)'];

        $this->get(hostUrl('directory', 'anuncio/'.$listing->slug), $human)->assertOk();
        $this->get(hostUrl('directory', 'anuncio/'.$listing->slug), ['User-Agent' => 'Googlebot/2.1'])->assertOk();
        $this->get(hostUrl('directory', 'ir/agendar/'.$listing->slug), $human);
        $this->get(hostUrl('directory', 'ir/agendar/'.$listing->slug), ['User-Agent' => 'WhatsApp link preview bot']);

        $stats = app(ListingStats::class)->summary($listing, 7);
        expect($stats['totals']['views'])->toBe(1)
            ->and($stats['totals']['booking'])->toBe(1)
            ->and($stats['peakHour'])->not->toBeNull()
            ->and($stats['labels'])->toHaveCount(7)
            ->and($stats['hours'])->toHaveCount(24)
            // O contador simples continua contando tudo.
            ->and($listing->refresh()->views)->toBe(2);
    });

    it('mostra a média da cidade só com 3 anúncios ou mais', function () {
        $listing = growthListing($this->tenant);
        expect(app(ListingStats::class)->summary($listing)['cityAverage'])->toBeNull();

        foreach (['bia', 'cris'] as $slug) {
            growthListing(TenantFactory::provisioned(plan: $this->plan, slug: $slug));
        }

        $summary = app(ListingStats::class)->summary($listing);
        expect($summary['cityAverage'])->toBe(0)->and($summary['cityCount'])->toBe(3);
    });

    it('marca o agendamento que veio do diretório', function () {
        $this->travelTo(local('2026-12-01 10:00'));
        $tenant = agendaTenant(slug: 'dani');
        $service = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 15000]);
        $payload = ['service_id' => $service->id, 'date' => '2026-12-02', 'time' => '10:00', 'name' => 'Carla Souza', 'email' => 'carla@exemplo.com', 'phone' => '15999990000'];

        $this->get(tenantUrl($tenant, 'agendar?utm_source=diretorio&utm_medium=anuncio'));
        $this->post(tenantUrl($tenant, 'agendar'), $payload)->assertSessionHasNoErrors();
        expect(Booking::query()->withoutGlobalScope(TenantScope::class)->sole()->origin)->toBe('diretorio');

        // Sem passar pelo diretório, sem origem.
        $this->flushSession();
        $this->post(tenantUrl($tenant, 'agendar'), [...$payload, 'time' => '11:00', 'email' => 'outra@exemplo.com'])->assertSessionHasNoErrors();
        expect(Booking::query()->withoutGlobalScope(TenantScope::class)->whereNull('origin')->count())->toBe(1);
    });

    it('mostra o desempenho no painel, com agendamentos vindos do diretório', function () {
        $listing = growthListing($this->tenant);
        $today = now((string) config('platform.default_timezone'));
        DB::table('listing_stats')->insert([
            ['directory_listing_id' => $listing->id, 'day' => $today->toDateString(), 'hour' => 21, 'views' => 10, 'whatsapp_clicks' => 3, 'booking_clicks' => 2],
            ['directory_listing_id' => $listing->id, 'day' => $today->subDays(2)->toDateString(), 'hour' => 10, 'views' => 4, 'whatsapp_clicks' => 0, 'booking_clicks' => 0],
        ]);

        app(CurrentTenant::class)->set($this->tenant);
        $customer = Customer::factory()->create();
        $service = Service::factory()->create();
        Booking::query()->create([
            'customer_id' => $customer->id, 'service_id' => $service->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(),
            'status' => BookingStatus::Pending, 'payment_status' => PaymentStatus::Unpaid, 'price_cents' => 100, 'source' => BookingSource::Site, 'origin' => 'diretorio',
        ]);
        app(CurrentTenant::class)->set(null);

        $this->actingAs($this->tenant->owner)->get(tenantUrl($this->tenant, 'painel/anuncio/desempenho?dias=7'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Painel/Directory/Stats')
                ->where('days', 7)
                ->where('stats.totals.views', 14)
                ->where('stats.totals.whatsapp', 3)
                ->where('stats.totals.booking', 2)
                ->where('stats.totals.bookings', 1)
                ->where('stats.totals.conversion', 35.7)
                ->where('stats.peakHour', 21));
    });
});

describe('SEO', function () {
    it('abre a página do bairro e do tipo com título, canônica e texto próprios', function () {
        growthListing($this->tenant);

        $this->get(hostUrl('directory', 'sorocaba-sp/centro'))
            ->assertOk()
            ->assertSee('<title>Massagistas em Centro, Sorocaba – SP · Diretório</title>', false)
            ->assertSee('<link rel="canonical" href="'.route('directory.city.neighborhood', ['sorocaba-sp', 'centro']).'">', false)
            ->assertSee('Massagistas em Centro, Sorocaba', false)
            ->assertDontSee('noindex');

        $this->get(hostUrl('directory', 'sorocaba-sp/tipo/nuru'))
            ->assertOk()
            ->assertSee('Massagem Nuru em Sorocaba', false)
            ->assertSee('Quanto custa uma massagem em Sorocaba?')
            ->assertSee('R$ 180');

        $this->get(hostUrl('directory', 'sorocaba-sp/bairro-que-nao-existe'))->assertNotFound();
        $this->get(hostUrl('directory', 'sorocaba-sp/tipo/inexistente'))->assertNotFound();
    });

    it('leva ?bairro= e ?tipo= para o endereço limpo e não indexa combinações com filtro', function () {
        growthListing($this->tenant);

        $this->get(hostUrl('directory', 'sorocaba-sp?bairro=centro'))->assertRedirect(hostUrl('directory', 'sorocaba-sp/centro'));
        $this->get(hostUrl('directory', 'sorocaba-sp?tipo=nuru&verificadas=1'))->assertRedirect(hostUrl('directory', 'sorocaba-sp/tipo/nuru?verificadas=1'));

        $this->get(hostUrl('directory', 'sorocaba-sp/centro?verificadas=1'))->assertOk()->assertSee('noindex,follow', false);
        $this->get(hostUrl('directory', 'sorocaba-sp?ordem=menor'))->assertSee('noindex,follow', false);
        $this->get(hostUrl('directory', 'sorocaba-sp'))->assertDontSee('noindex');
    });

    it('publica dados estruturados na cidade e no perfil', function () {
        $listing = growthListing($this->tenant);
        $listing->forceFill(['rating_avg' => 4.5, 'rating_count' => 2])->save();

        $city = $this->get(hostUrl('directory', 'sorocaba-sp'))->assertOk();
        $city->assertSee('application/ld+json', false)
            ->assertSee('"@type":"ItemList"', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertSee('"@type":"FAQPage"', false);

        $profile = $this->get(hostUrl('directory', 'anuncio/'.$listing->slug))->assertOk();
        $profile->assertSee('"@type":"HealthAndBeautyBusiness"', false)
            ->assertSee('"@type":"AggregateRating"', false)
            ->assertSee('"addressLocality":"Sorocaba"', false)
            ->assertSee('"priceRange":"R$ 180"', false);
    });

    it('gera o mapa do site com cidades, bairros, tipos e perfis, e o robots.txt', function () {
        $listing = growthListing($this->tenant);

        $xml = $this->get(hostUrl('directory', 'sitemap.xml'))->assertOk();
        expect($xml->headers->get('Content-Type'))->toContain('application/xml');
        $xml->assertSee('<urlset', false)
            ->assertSee(route('directory.home'), false)
            ->assertSee(route('directory.city', 'sorocaba-sp'), false)
            ->assertSee(route('directory.city.neighborhood', ['sorocaba-sp', 'centro']), false)
            ->assertSee(route('directory.city.type', ['sorocaba-sp', 'nuru']), false)
            ->assertSee(route('directory.show', $listing->slug), false);

        $this->get(hostUrl('directory', 'robots.txt'))->assertOk()
            ->assertSee('Sitemap: '.route('directory.sitemap'))
            ->assertSee('Disallow: /ir/');
    });
});

describe('verificação', function () {
    function verificationFiles(): array
    {
        return [UploadedFile::fake()->image('doc.jpg', 800, 600), UploadedFile::fake()->image('selfie.jpg', 800, 600)];
    }

    it('guarda os arquivos no disco privado e bloqueia um segundo pedido em análise', function () {
        $listing = growthListing($this->tenant);
        [$doc, $selfie] = verificationFiles();

        $this->actingAs($this->tenant->owner)
            ->post(tenantUrl($this->tenant, 'painel/anuncio/verificacao'), ['document' => $doc, 'selfie' => $selfie])
            ->assertSessionHas('success');

        $verification = ListingVerification::query()->withoutGlobalScope(TenantScope::class)->sole();
        expect($verification->status)->toBe(ListingVerification::PENDING);
        Storage::disk(ListingVerification::DISK)->assertExists([$verification->document_path, $verification->selfie_path]);
        // Nada vai para o disco público.
        expect(Storage::disk('public')->allFiles('verificacoes'))->toBe([]);

        [$doc2, $selfie2] = verificationFiles();
        $this->actingAs($this->tenant->owner)
            ->post(tenantUrl($this->tenant, 'painel/anuncio/verificacao'), ['document' => $doc2, 'selfie' => $selfie2])
            ->assertSessionHasErrors('verification');

        $this->actingAs($this->tenant->owner)->get(tenantUrl($this->tenant, 'painel/anuncio'))
            ->assertInertia(fn (Assert $page) => $page->where('verification.status', 'pending')->where('verification.canSubmit', false));
        expect($listing->refresh()->isVerified())->toBeFalse();
    });

    it('recusa arquivo que não é imagem', function () {
        growthListing($this->tenant);

        $this->actingAs($this->tenant->owner)
            ->post(tenantUrl($this->tenant, 'painel/anuncio/verificacao'), [
                'document' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
                'selfie' => UploadedFile::fake()->image('s.jpg'),
            ])->assertSessionHasErrors('document');
    });

    it('aprovar dá o selo e apaga os documentos', function () {
        $listing = growthListing($this->tenant);
        [$doc, $selfie] = verificationFiles();
        $verification = app(Verifications::class)->submit($listing, $doc, $selfie);
        $paths = [$verification->document_path, $verification->selfie_path];

        app(Verifications::class)->approve($verification);

        expect($listing->refresh()->isVerified())->toBeTrue()
            ->and($verification->refresh()->status)->toBe(ListingVerification::APPROVED)
            ->and($verification->document_path)->toBeNull();
        Storage::disk(ListingVerification::DISK)->assertMissing($paths);
    });

    it('recusar guarda o motivo, apaga os documentos e libera novo envio', function () {
        $listing = growthListing($this->tenant);
        [$doc, $selfie] = verificationFiles();
        $verification = app(Verifications::class)->submit($listing, $doc, $selfie);
        $paths = [$verification->document_path, $verification->selfie_path];

        app(Verifications::class)->reject($verification, 'Documento ilegível');

        Storage::disk(ListingVerification::DISK)->assertMissing($paths);
        expect($listing->refresh()->isVerified())->toBeFalse();

        $this->actingAs($this->tenant->owner)->get(tenantUrl($this->tenant, 'painel/anuncio'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('verification.status', 'rejected')
                ->where('verification.reason', 'Documento ilegível')
                ->where('verification.canSubmit', true));

        // Decidir duas vezes não pode.
        expect(fn () => app(Verifications::class)->approve($verification->refresh()))->toThrow(ValidationException::class);
    });

    it('só o super admin abre os arquivos, e só com link assinado', function () {
        $listing = growthListing($this->tenant);
        [$doc, $selfie] = verificationFiles();
        $verification = app(Verifications::class)->submit($listing, $doc, $selfie);
        $admin = User::factory()->create(['is_super_admin' => true]);
        $signed = URL::temporarySignedRoute('admin.verification.file', now()->addMinutes(10), ['verification' => $verification->id, 'kind' => 'documento']);
        $unsigned = route('admin.verification.file', ['verification' => $verification->id, 'kind' => 'documento']);

        $this->get($signed)->assertForbidden();
        $this->actingAs($this->tenant->owner)->get($signed)->assertForbidden();
        $this->actingAs($admin)->get($unsigned)->assertForbidden();
        $this->actingAs($admin)->get($signed)->assertOk();

        $this->travel(11)->minutes();
        $this->actingAs($admin)->get($signed)->assertForbidden();
    });

    it('a fila da agência abre, e a limpeza apaga o que sobrou', function () {
        $listing = growthListing($this->tenant);
        [$doc, $selfie] = verificationFiles();
        $verification = app(Verifications::class)->submit($listing, $doc, $selfie);
        $paths = [$verification->document_path, $verification->selfie_path];
        $admin = User::factory()->create(['is_super_admin' => true]);

        $this->actingAs($admin)->get(hostUrl('admin', 'listing-verifications'))->assertOk()->assertSee('Em análise');
        $this->actingAs($admin)->get(hostUrl('admin', 'directory-reviews'))->assertOk();

        app(Verifications::class)->purge($this->tenant->id);
        Storage::disk(ListingVerification::DISK)->assertMissing($paths);
        expect($verification->refresh()->document_path)->toBeNull();
    });
});

it('as telas novas do admin abrem', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);
    $listing = growthListing($this->tenant);
    app(Boosts::class)->grantCourtesy($listing, 3);

    $this->actingAs($admin)->get(hostUrl('admin', 'boost-plans'))->assertOk()->assertSee('Destaque 7 dias');
    $this->actingAs($admin)->get(hostUrl('admin', 'directory-listings'))->assertOk()->assertSee('Destaque até');
    expect(DirectoryReview::query()->withoutGlobalScope(TenantScope::class)->count())->toBe(0);
});
