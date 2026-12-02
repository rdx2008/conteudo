<?php

use App\Domains\Directory\DirectoryListings;
use App\Domains\Directory\DirectoryReviews;
use App\Domains\Directory\ListingHours;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\Module;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\DirectoryListing;
use App\Models\DirectoryReview;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkingHour;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantScope;
use Database\Factories\TenantFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Novo layout do diretório: página da cidade com filtros, perfil com
| valores, características, horários e contato, e avaliações só de quem
| teve atendimento concluído, moderadas pela agência.
*/

beforeEach(function () {
    Storage::fake('public');
    $this->plan = Plan::factory()->withModules([Module::Scheduling, Module::Bio, Module::Directory])->create();
    $this->tenant = TenantFactory::provisioned(plan: $this->plan, slug: 'ana');
    $this->tenant->forceFill(['whatsapp' => '15999990000'])->save();
});

/** Anúncio publicado com os campos novos; volta sem tenant atual. */
function profileListing(Tenant $tenant, array $overrides = []): DirectoryListing
{
    app(CurrentTenant::class)->set($tenant);
    $service = app(DirectoryListings::class);
    $listing = $service->forTenant($tenant);
    $service->save($listing, array_merge([
        'title' => $tenant->name.' Massagens',
        'description' => 'Atendimento com hora marcada.',
        'tagline' => 'Relaxante e terapêutica.',
        'city' => 'Sorocaba',
        'state' => 'SP',
        'neighborhood' => 'Centro',
        'prices' => [['label' => 'Relaxante · 1 hora', 'cents' => 18000], ['label' => 'Pedras · 90 min', 'cents' => 26000]],
        'specs' => [['label' => 'Formação', 'value' => 'Massoterapia']],
        'service_locations' => ['espaco', 'hotel'],
        'payment_methods' => ['pix', 'cartao'],
    ], $overrides));
    $service->setCover($listing, UploadedFile::fake()->image('capa.jpg', 600, 800));
    $service->approve($listing);
    app(CurrentTenant::class)->set(null);

    return $listing->refresh();
}

function completedBooking(Tenant $tenant, string $customerName = 'Carla Mendes', BookingStatus $status = BookingStatus::Completed): Booking
{
    app(CurrentTenant::class)->set($tenant);
    $service = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 18000]);
    $customer = Customer::factory()->create(['name' => $customerName]);
    $start = now()->subDays(2)->startOfHour();
    $booking = Booking::query()->create([
        'customer_id' => $customer->id,
        'service_id' => $service->id,
        'starts_at' => $start,
        'ends_at' => $start->copy()->addHour(),
        'status' => $status,
        'payment_status' => PaymentStatus::Paid,
        'price_cents' => 18000,
        'paid_cents' => 18000,
        'source' => BookingSource::Site,
    ]);
    app(CurrentTenant::class)->set(null);

    return $booking;
}

describe('painel', function () {
    it('salva valores, características, atendimento e pagamento, e calcula o "a partir de"', function () {
        $this->actingAs($this->tenant->owner)->put(tenantUrl($this->tenant, 'painel/anuncio'), [
            'title' => 'Ana Massagens',
            'tagline' => 'Com hora marcada',
            'city' => 'Sorocaba',
            'state' => 'SP',
            'prices' => [['label' => 'Relaxante 1h', 'price' => '180,00'], ['label' => 'Express', 'price' => '95.5']],
            'specs' => [['label' => 'Idiomas', 'value' => 'Português']],
            'service_locations' => ['hotel', 'espaco'],
            'payment_methods' => ['pix'],
        ])->assertSessionHasNoErrors();

        $listing = DirectoryListing::query()->withoutGlobalScope(TenantScope::class)->sole();
        expect($listing->prices)->toBe([['label' => 'Relaxante 1h', 'cents' => 18000], ['label' => 'Express', 'cents' => 9550]])
            ->and($listing->price_from_cents)->toBe(9550)
            ->and($listing->specs)->toBe([['label' => 'Idiomas', 'value' => 'Português']])
            ->and($listing->service_locations)->toBe(['espaco', 'hotel'])
            ->and($listing->payment_methods)->toBe(['pix'])
            ->and($listing->tagline)->toBe('Com hora marcada');
    });

    it('recusa opção de atendimento desconhecida e valor mal escrito', function () {
        $this->actingAs($this->tenant->owner)->put(tenantUrl($this->tenant, 'painel/anuncio'), [
            'title' => 'Ana', 'city' => 'Sorocaba', 'state' => 'SP',
            'prices' => [['label' => 'X', 'price' => 'cem reais']],
            'service_locations' => ['motel'],
        ])->assertSessionHasErrors(['prices.0.price', 'service_locations.0']);
    });

    it('sem tabela própria usa os serviços e acompanha a mudança de preço', function () {
        $listing = profileListing($this->tenant, ['prices' => []]);
        expect($listing->price_from_cents)->toBeNull();

        app(CurrentTenant::class)->set($this->tenant);
        $service = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 15000, 'is_active' => true]);
        expect($listing->refresh()->price_from_cents)->toBe(15000);

        $service->update(['price_cents' => 12000]);
        expect($listing->refresh()->price_from_cents)->toBe(12000)
            ->and(app(DirectoryListings::class)->priceTable($listing))->toBe([['label' => 'Relaxante · 60 min', 'cents' => 12000]]);
    });

    it('liga e desliga o "disponível agora" e envia vídeo até o limite', function () {
        $owner = $this->tenant->owner;
        profileListing($this->tenant);

        $this->actingAs($owner)->post(tenantUrl($this->tenant, 'painel/anuncio/disponivel'), ['on' => true])->assertSessionHas('success');
        $listing = DirectoryListing::query()->withoutGlobalScope(TenantScope::class)->sole();
        expect($listing->isAvailableNow())->toBeTrue();

        $this->travel(DirectoryListing::AVAILABLE_HOURS + 1)->hours();
        expect($listing->refresh()->isAvailableNow())->toBeFalse();

        foreach (range(1, DirectoryListing::MAX_VIDEOS) as $i) {
            $this->actingAs($owner)->post(tenantUrl($this->tenant, 'painel/anuncio/videos'), [
                'file' => UploadedFile::fake()->create("v{$i}.mp4", 500, 'video/mp4'),
            ])->assertSessionHas('success');
        }
        $this->actingAs($owner)->post(tenantUrl($this->tenant, 'painel/anuncio/videos'), [
            'file' => UploadedFile::fake()->create('extra.mp4', 500, 'video/mp4'),
        ])->assertSessionHasErrors('file');

        expect($listing->refresh()->videos)->toHaveCount(DirectoryListing::MAX_VIDEOS);
    });

    it('mostra a tela do anúncio com os campos novos', function () {
        profileListing($this->tenant);

        $this->actingAs($this->tenant->owner)->get(tenantUrl($this->tenant, 'painel/anuncio'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Painel/Directory/Index')
                ->where('listing.tagline', 'Relaxante e terapêutica.')
                ->where('listing.prices.0.price', '180,00')
                ->has('locations', 4)
                ->has('reviews', 0));
    });
});

describe('portal', function () {
    it('abre a página da cidade com bairros, valor e selos', function () {
        $listing = profileListing($this->tenant);
        $listing->forceFill(['verified_at' => now()])->save();

        $this->get(hostUrl('directory', 'sorocaba-sp'))
            ->assertOk()
            ->assertSee('Massagistas em Sorocaba')
            ->assertSee('Ana Massagens')
            ->assertSee('a partir de', false)
            ->assertSee('R$ 180')
            ->assertSee('aria-label="Verificada"', false)
            ->assertSee('Centro')
            // Botão de tema claro/escuro e o aro dos destaques no topo.
            ->assertSee('data-theme-toggle', false)
            ->assertSee('class="story', false);

        $this->get(hostUrl('directory', 'curitiba-pr'))->assertNotFound();
    });

    it('filtra por verificada, disponível, atendimento, pagamento e faixa de valor', function () {
        profileListing($this->tenant);
        $bia = TenantFactory::provisioned(plan: $this->plan, slug: 'bia');
        $other = profileListing($bia, [
            'prices' => [['label' => '1 hora', 'cents' => 30000]],
            'service_locations' => ['domicilio'],
            'payment_methods' => ['dinheiro'],
        ]);
        $other->forceFill(['verified_at' => now(), 'available_until' => now()->addHour()])->save();

        $see = fn (string $query) => $this->get(hostUrl('directory', 'sorocaba-sp'.$query))->assertOk();

        $see('?verificadas=1')->assertSee('Bia Massagens')->assertDontSee('Ana Massagens');
        $see('?disponivel=1')->assertSee('Bia Massagens')->assertDontSee('Ana Massagens');
        $see('?local[]=hotel')->assertSee('Ana Massagens')->assertDontSee('Bia Massagens');
        $see('?pagamento[]=dinheiro')->assertSee('Bia Massagens')->assertDontSee('Ana Massagens');
        $see('?valor=ate-150')->assertDontSee('Ana Massagens')->assertDontSee('Bia Massagens');
        $see('?valor=acima-250')->assertSee('Bia Massagens')->assertDontSee('Ana Massagens');
        $see('?valor=150-250')->assertSee('Ana Massagens')->assertDontSee('Bia Massagens');
        // Filtro inválido é ignorado, não quebra a página.
        $see('?local[]=motel&valor=xyz&ordem=hack')->assertSee('Ana Massagens')->assertSee('Bia Massagens');

        // Menor valor primeiro.
        $this->get(hostUrl('directory', 'sorocaba-sp?ordem=menor'))->assertSeeInOrder(['Ana Massagens', 'Bia Massagens']);
        $this->get(hostUrl('directory', 'sorocaba-sp?ordem=maior'))->assertSeeInOrder(['Bia Massagens', 'Ana Massagens']);
    });

    it('leva a busca para a cidade e avisa quando não acha', function () {
        profileListing($this->tenant);

        $this->get(hostUrl('directory', 'buscar?q=soroca'))->assertRedirect(hostUrl('directory', 'sorocaba-sp'));
        $this->get(hostUrl('directory', 'buscar?q=Manaus'))->assertRedirect(route('directory.home'))->assertSessionHas('search_miss', 'Manaus');
    });

    it('mostra o perfil com valores, características, horários e pagamento', function () {
        $listing = profileListing($this->tenant);
        app(CurrentTenant::class)->set($this->tenant);
        foreach (range(1, 5) as $d) {
            WorkingHour::query()->create(['weekday' => $d, 'start_time' => '09:00', 'end_time' => '12:00']);
            WorkingHour::query()->create(['weekday' => $d, 'start_time' => '13:00', 'end_time' => '19:00']);
        }
        WorkingHour::query()->create(['weekday' => 6, 'start_time' => '10:00', 'end_time' => '14:00']);
        app(CurrentTenant::class)->set(null);

        $this->get(hostUrl('directory', 'anuncio/'.$listing->slug))
            ->assertOk()
            ->assertSee('Relaxante e terapêutica.')
            ->assertSee('Relaxante · 1 hora')
            ->assertSee('R$ 260')
            ->assertSee('Formação')
            ->assertSee('Massoterapia')
            ->assertSee('Seg a Sex')
            ->assertSee('09h às 19h')
            ->assertSee('Sáb')
            ->assertSee('Pix, Cartão')
            ->assertSee('Chamar no WhatsApp')
            ->assertSee(route('directory.whatsapp', $listing->slug), false);

        expect(ListingHours::forTenant($this->tenant->id))->toBe([
            ['days' => 'Seg a Sex', 'hours' => '09h às 19h'],
            ['days' => 'Sáb', 'hours' => '10h às 14h'],
            ['days' => 'Dom', 'hours' => 'Fechado'],
        ]);
    });

    it('conta o clique no WhatsApp e abre a conversa com a mensagem', function () {
        $listing = profileListing($this->tenant);

        $response = $this->get(hostUrl('directory', 'ir/whatsapp/'.$listing->slug));
        $response->assertRedirect();
        expect($response->headers->get('Location'))->toStartWith('https://wa.me/5515999990000?text=')
            ->and($listing->refresh()->whatsapp_clicks)->toBe(1);
    });

    it('sem WhatsApp cadastrado o botão leva ao agendamento', function () {
        $this->tenant->forceFill(['whatsapp' => null])->save();
        $listing = profileListing($this->tenant);

        $this->get(hostUrl('directory', 'anuncio/'.$listing->slug))->assertDontSee('Chamar no WhatsApp')->assertSee('Agendar horário');
        $this->get(hostUrl('directory', 'ir/whatsapp/'.$listing->slug))->assertNotFound();
    });
});

describe('avaliações', function () {
    it('só quem teve atendimento concluído avalia, uma vez, e aparece depois da aprovação', function () {
        $listing = profileListing($this->tenant);
        $booking = completedBooking($this->tenant, 'Carla Mendes Souza');
        $url = hostUrl('directory', 'anuncio/'.$listing->slug.'/avaliar/'.$booking->manage_token);

        $this->get($url)->assertOk()->assertSee('Como foi o atendimento');
        $this->post($url, ['rating' => 5, 'comment' => 'Excelente atendimento'])->assertRedirect(hostUrl('directory', 'anuncio/'.$listing->slug));

        $review = DirectoryReview::query()->withoutGlobalScope(TenantScope::class)->sole();
        expect($review->status)->toBe(DirectoryReview::PENDING)
            ->and($review->author_name)->toBe('Carla S.')
            ->and($review->tenant_id)->toBe($this->tenant->id);

        // Pendente não aparece nem conta na nota.
        $this->get(hostUrl('directory', 'anuncio/'.$listing->slug))->assertDontSee('Excelente atendimento');
        expect($listing->refresh()->rating_count)->toBe(0);

        app(DirectoryReviews::class)->approve($review);
        expect($listing->refresh()->rating_count)->toBe(1)->and($listing->rating())->toBe(5.0);
        $this->get(hostUrl('directory', 'anuncio/'.$listing->slug))->assertSee('Excelente atendimento')->assertSee('Carla S.');

        // O mesmo link não avalia de novo.
        $this->get($url)->assertSee('Link de avaliação indisponível');
        $this->post($url, ['rating' => 1])->assertForbidden();
    });

    it('recusa atendimento não concluído, de outra profissional ou fora do prazo', function () {
        $listing = profileListing($this->tenant);
        $confirmed = completedBooking($this->tenant, status: BookingStatus::Confirmed);
        $bia = TenantFactory::provisioned(plan: $this->plan, slug: 'bia');
        $foreign = completedBooking($bia);
        $old = completedBooking($this->tenant);
        $old->forceFill(['starts_at' => now()->subDays(DirectoryReview::WINDOW_DAYS + 1)])->save();

        foreach ([$confirmed, $foreign, $old] as $booking) {
            $this->post(hostUrl('directory', 'anuncio/'.$listing->slug.'/avaliar/'.$booking->manage_token), ['rating' => 5])->assertForbidden();
        }

        expect(DirectoryReview::query()->withoutGlobalScope(TenantScope::class)->count())->toBe(0);
    });

    it('recusar uma avaliação aprovada tira da média', function () {
        $listing = profileListing($this->tenant);
        $reviews = app(DirectoryReviews::class);
        $a = $reviews->submit($listing, completedBooking($this->tenant, 'Ana'), 5, null);
        $b = $reviews->submit($listing, completedBooking($this->tenant, 'Bea'), 2, null);
        $reviews->approve($a);
        $reviews->approve($b);
        expect($listing->refresh()->rating())->toBe(3.5);

        $reviews->reject($b);
        expect($listing->refresh()->rating_count)->toBe(1)->and($listing->rating())->toBe(5.0);
    });

    it('a página da reserva concluída mostra o link para avaliar', function () {
        $listing = profileListing($this->tenant);
        $booking = completedBooking($this->tenant);

        $this->get(tenantUrl($this->tenant, 'reserva/'.$booking->manage_token))
            ->assertOk()
            ->assertSee('Avaliar atendimento')
            ->assertSee('/anuncio/'.$listing->slug.'/avaliar/'.$booking->manage_token, false);
    });

    it('a agência modera avaliações e marca anúncio como verificado', function () {
        $listing = profileListing($this->tenant);
        app(DirectoryReviews::class)->submit($listing, completedBooking($this->tenant), 4, 'Muito bom');
        $admin = User::factory()->create(['is_super_admin' => true]);

        $this->actingAs($admin)->get(hostUrl('admin', 'directory-reviews'))->assertOk()->assertSee('Muito bom');

        app(DirectoryListings::class)->setVerified($listing, true);
        expect($listing->refresh()->isVerified())->toBeTrue();
        $this->actingAs($admin)->get(hostUrl('admin', 'directory-listings'))->assertOk();
    });
});
