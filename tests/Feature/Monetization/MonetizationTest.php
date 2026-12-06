<?php

use App\Domains\Monetization\CustomerAuth;
use App\Domains\Monetization\PackageSales;
use App\Domains\Monetization\VaultAccess;
use App\Domains\Monetization\VipMemberships;
use App\Domains\Payments\Checkout;
use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\SchedulingException;
use App\Domains\Scheduling\SchedulingSettings;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingSource;
use App\Enums\ChargeStatus;
use App\Enums\Module;
use App\Enums\PaymentMethod;
use App\Enums\VaultAccessTier;
use App\Enums\VipStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\MessageLog;
use App\Models\Order;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantPaymentSettings;
use App\Models\User;
use App\Models\VaultConsent;
use App\Models\VaultGrant;
use App\Models\VaultItem;
use App\Models\VaultMedia;
use App\Models\VipPlan;
use App\Models\VipSubscription;
use App\Models\WorkingHour;
use App\Support\Tenancy\CurrentTenant;
use Database\Factories\TenantFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/*
| Critério de pronto da Fase 5: a compra de cada produto libera o efeito
| correto (pacote vira crédito, VIP ativa, pack libera), com verificação
| de idade e autorização da profissional a cada envio.
| Hoje (São Paulo): terça, 01/12/2026.
*/

beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));
    Mail::fake();
    Storage::fake('local');

    $plan = Plan::factory()->withModules([Module::Scheduling, Module::Bio, Module::Packages, Module::Vip, Module::Vault])->create();
    $this->owner = User::factory()->create();
    $this->tenant = TenantFactory::provisioned(plan: $plan, slug: 'ana', owner: $this->owner);
    $this->tenant->members()->syncWithoutDetaching([$this->owner->id => ['role' => 'owner']]);
    app(CurrentTenant::class)->set($this->tenant);

    foreach (range(1, 6) as $weekday) {
        WorkingHour::query()->create(['weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '18:00']);
    }
    SchedulingSettings::save($this->tenant, SchedulingSettings::DEFAULTS);

    TenantPaymentSettings::query()->create([
        'asaas_api_key' => '$aact_'.'hmlg_'.str_repeat('0', 30).'monetiza1',
        'asaas_key_hint' => 'za1',
        'environment' => 'sandbox',
        'webhook_id' => 'wh_1',
        'webhook_token' => 'token-do-webhook-da-ana-com-quarenta-caracteres',
        'validated_at' => now(),
    ]);

    $this->massage = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 15000]);
    $this->other = Service::factory()->create(['name' => 'Shiatsu Teste', 'duration_minutes' => 60, 'price_cents' => 18000]);
    $this->customer = Customer::factory()->create(['name' => 'Carla', 'email' => 'carla@exemplo.com', 'phone' => '11999990000']);
});

/** Simula o webhook do Asaas confirmando o pedido. */
function payOrder(Order $order): Payment
{
    $payment = $order->payments()->create([
        'gateway' => 'asaas',
        'environment' => 'sandbox',
        'gateway_charge_id' => 'pay_'.$order->id,
        'method' => PaymentMethod::Pix,
        'amount_cents' => $order->total_cents,
        'status' => ChargeStatus::Pending,
    ]);

    app(Checkout::class)->markPaid($payment);

    return $payment;
}

function site(string $path = '/'): string
{
    return tenantUrl(test()->tenant, $path);
}

/** Entra como cliente pelo link mágico. */
function loginAsCustomer(Customer $customer): void
{
    $url = app(CustomerAuth::class)->loginUrl($customer);
    test()->post($url)->assertRedirect('/conta');
}

function passAgeGate(): void
{
    test()->post(site('packs/idade'), ['birthdate' => '1990-05-10', 'accept' => '1', 'para' => '/packs']);
}

describe('pacotes de crédito', function () {
    it('vende pelo site e, pago, vira crédito com validade', function () {
        $package = Package::query()->create(['name' => '5 horas', 'credits' => 5, 'price_cents' => 60000, 'validity_days' => 90]);

        $this->get(site('pacotes'))->assertOk()->assertSee('5 horas')->assertSee('R$ 600,00');

        $response = $this->post(site("pacotes/{$package->id}/comprar"), [
            'name' => 'Bruna', 'email' => 'Bruna@Exemplo.com', 'phone' => '11988880000',
        ]);

        $order = Order::query()->with('items')->sole();
        $response->assertRedirect(route('checkout.show', ['token' => $order->token]));
        expect($order->total_cents)->toBe(60000)
            ->and($order->items->sole()->purchasable_type)->toBe('package')
            ->and($order->customer->email)->toBe('bruna@exemplo.com');

        $payment = payOrder($order);
        app(Checkout::class)->markPaid($payment->refresh()); // webhook repetido

        $bought = CustomerPackage::query()->sole();
        expect($bought->credits)->toBe(5)
            ->and($bought->expires_at->toDateString())->toBe('2027-03-01')
            ->and(app(Wallet::class)->balance($order->customer))->toBe(300);

        $notice = MessageLog::query()->where('event', 'purchase.confirmed.customer')->sole();
        expect($notice->body)->toContain('5 horas')
            ->and($notice->body)->toContain('/conta/acesso/'.$order->customer_id);
    });

    it('reaproveita o pedido aberto se clicar em comprar de novo', function () {
        $package = Package::query()->create(['name' => '5 horas', 'credits' => 5, 'price_cents' => 60000]);
        loginAsCustomer($this->customer);

        $this->post(site("pacotes/{$package->id}/comprar"));
        $this->post(site("pacotes/{$package->id}/comprar"));

        expect(Order::query()->count())->toBe(1);
    });

    it('crédito restrito só vale para os serviços do pacote', function () {
        $package = Package::query()->create(['name' => 'Só relaxante', 'credits' => 2, 'price_cents' => 20000, 'service_ids' => [$this->massage->id]]);
        app(PackageSales::class)->grant($this->customer, $package);
        $wallet = app(Wallet::class);

        expect($wallet->balance($this->customer, Wallet::KIND_HOURS, $this->massage->id))->toBe(120)
            ->and($wallet->balance($this->customer, Wallet::KIND_HOURS, $this->other->id))->toBe(0);

        $bookings = app(BookingService::class);

        expect(fn () => $bookings->create($this->customer, $this->other, local('2026-12-03 10:00'), BookingSource::Site, useCredit: true))
            ->toThrow(SchedulingException::class, 'Saldo de créditos insuficiente.');

        $ok = $bookings->create($this->customer, $this->massage, local('2026-12-03 14:00'), BookingSource::Site, useCredit: true);
        expect($ok->isCovered())->toBeTrue()
            ->and($wallet->balance($this->customer, Wallet::KIND_HOURS, $this->massage->id))->toBe(60);
    });

    it('a profissional concede pacote sem cobrança', function () {
        $package = Package::query()->create(['name' => '3 horas', 'credits' => 3, 'price_cents' => 36000]);

        $this->actingAs($this->owner)
            ->post(site('painel/pacotes/conceder'), ['customer_id' => $this->customer->id, 'package_id' => $package->id])
            ->assertSessionHasNoErrors();

        expect(app(Wallet::class)->balance($this->customer))->toBe(180)
            ->and(CustomerPackage::query()->sole()->granted_by)->toBe($this->owner->id);
    });

    it('cria, edita e não exclui pacote vendido', function () {
        $this->actingAs($this->owner);

        $this->post(site('painel/pacotes'), ['name' => '10 horas', 'credits' => 10, 'price' => '1100.50', 'validity_days' => 180, 'service_ids' => [$this->massage->id]])
            ->assertSessionHasNoErrors();

        $package = Package::query()->sole();
        expect($package->price_cents)->toBe(110050)->and($package->service_ids)->toBe([$this->massage->id]);

        app(PackageSales::class)->grant($this->customer, $package);
        $this->delete(site("painel/pacotes/{$package->id}"))->assertSessionHas('error');
        expect(Package::query()->count())->toBe(1);
    });
});

describe('área do cliente', function () {
    it('manda o link de acesso sem revelar quem é cliente', function () {
        $this->post(site('conta/entrar'), ['email' => 'CARLA@exemplo.com'])->assertSessionHas('success');
        $this->post(site('conta/entrar'), ['email' => 'ninguem@exemplo.com'])->assertSessionHas('success');

        $log = MessageLog::query()->where('event', 'customer.login')->sole();
        expect($log->recipient)->toBe('carla@exemplo.com')
            ->and($log->body)->toContain('/conta/acesso/'.$this->customer->id);
    });

    it('entra pelo link assinado e recusa link alterado ou vencido', function () {
        $url = app(CustomerAuth::class)->loginUrl($this->customer);

        $this->get(str_replace('para=%2Fconta', 'para=%2Fpacotes', $url))->assertForbidden();

        // Abrir (ou a prévia do WhatsApp) não gasta o link nem entra.
        $this->get($url)->assertOk()->assertSee('Entrando na sua conta');
        $this->get(site('conta'))->assertRedirect(site('conta/entrar'));

        $this->post($url)->assertRedirect('/conta');
        $this->get(site('conta'))->assertOk()->assertSee('Olá, Carla');

        // Uso único: depois de sair, o mesmo link não abre a conta de novo.
        $this->post(site('conta/sair'));
        $this->post($url)->assertRedirect(site('conta/entrar'));
        $this->get(site('conta'))->assertRedirect(site('conta/entrar'));

        $this->travel(31)->minutes();
        $this->get($url)->assertForbidden();
    });

    it('não deixa um cliente de outra profissional entrar', function () {
        $other = TenantFactory::provisioned(slug: 'bia');
        $stranger = app(CurrentTenant::class)->run($other, fn () => Customer::factory()->create());

        $url = app(CustomerAuth::class)->loginUrl($stranger);

        $this->get($url)->assertNotFound();
        $this->post($url)->assertNotFound();
    });

    it('agenda pelo site usando os créditos, logado', function () {
        $package = Package::query()->create(['name' => '2 horas', 'credits' => 2, 'price_cents' => 20000]);
        app(PackageSales::class)->grant($this->customer, $package);
        loginAsCustomer($this->customer);

        $this->get(site('agendar?servico='.$this->massage->id.'&data=2026-12-03&hora=10:00'))
            ->assertSee('Usar meus créditos');

        $this->post(site('agendar'), [
            'service_id' => $this->massage->id, 'date' => '2026-12-03', 'time' => '10:00', 'use_credit' => '1',
        ])->assertSessionHasNoErrors();

        $booking = Booking::query()->sole();
        expect($booking->customer_id)->toBe($this->customer->id)
            ->and($booking->credit_minutes_used)->toBe(60)
            ->and(app(Wallet::class)->balance($this->customer))->toBe(60);
    });

    it('sem login, use_credit é ignorado', function () {
        $package = Package::query()->create(['name' => '2 horas', 'credits' => 2, 'price_cents' => 20000]);
        app(PackageSales::class)->grant($this->customer, $package);

        $this->post(site('agendar'), [
            'service_id' => $this->massage->id, 'date' => '2026-12-03', 'time' => '10:00', 'use_credit' => '1',
            'name' => 'Carla', 'email' => 'carla@exemplo.com', 'phone' => '11999990000',
        ]);

        expect(Booking::query()->sole()->credit_minutes_used)->toBe(0)
            ->and(app(Wallet::class)->balance($this->customer))->toBe(120);
    });
});

describe('VIP', function () {
    beforeEach(function () {
        $this->gold = VipPlan::query()->create(['name' => 'Ouro', 'price_cents' => 19900, 'period_days' => 30, 'vault_access' => true, 'credits' => 2]);
        $this->silver = VipPlan::query()->create(['name' => 'Prata', 'price_cents' => 9900, 'period_days' => 30, 'vault_access' => false, 'credits' => 0]);
    });

    it('assinatura paga ativa o plano e concede os créditos', function () {
        loginAsCustomer($this->customer);
        $this->post(site("vip/{$this->gold->id}/assinar"));

        payOrder(Order::query()->sole());

        $sub = VipSubscription::query()->sole();
        expect($sub->status)->toBe(VipStatus::Active)
            ->and($sub->expires_at->toDateString())->toBe('2026-12-31')
            ->and(app(Wallet::class)->balance($this->customer))->toBe(120)
            ->and(app(VipMemberships::class)->hasVaultAccess($this->customer))->toBeTrue();
    });

    it('renovar soma o período; trocar de plano encerra o anterior', function () {
        $vip = app(VipMemberships::class);
        $vip->subscribe($this->customer, $this->gold);

        $this->travelTo(local('2026-12-20 10:00'));
        $renewed = $vip->subscribe($this->customer, $this->gold);
        expect($renewed->expires_at->toDateString())->toBe('2027-01-30');

        $switched = $vip->subscribe($this->customer, $this->silver);
        expect($switched->expires_at->toDateString())->toBe('2027-01-19')
            ->and(VipSubscription::query()->where('status', VipStatus::Active)->count())->toBe(1)
            ->and($vip->hasVaultAccess($this->customer))->toBeFalse()
            // Créditos das duas assinaturas Ouro continuam.
            ->and(app(Wallet::class)->balance($this->customer))->toBe(240);
    });

    it('rotina vence as assinaturas e avisa 7 dias antes, uma vez', function () {
        app(VipMemberships::class)->subscribe($this->customer, $this->gold);

        $this->travelTo(local('2026-12-25 08:00'));
        $this->artisan('monetization:daily')->assertSuccessful();
        $this->artisan('monetization:daily')->assertSuccessful();
        expect(MessageLog::query()->where('event', 'vip.expiring.customer')->count())->toBe(1);

        $this->travelTo(local('2027-01-01 08:00'));
        $this->artisan('monetization:daily')->assertSuccessful();
        expect(VipSubscription::query()->sole()->status)->toBe(VipStatus::Expired);
    });

    it('a profissional libera e cancela VIP', function () {
        $this->actingAs($this->owner)
            ->post(site('painel/vip/conceder'), ['customer_id' => $this->customer->id, 'vip_plan_id' => $this->gold->id])
            ->assertSessionHasNoErrors();

        $sub = VipSubscription::query()->sole();
        expect($sub->granted_by)->toBe($this->owner->id);

        $this->post(site("painel/vip/assinaturas/{$sub->id}/cancelar"));
        expect($sub->fresh()->status)->toBe(VipStatus::Canceled)
            ->and(app(VipMemberships::class)->current($this->customer))->toBeNull();
    });
});

describe('packs +18', function () {
    beforeEach(function () {
        $consent = VaultConsent::query()->create(['terms_version' => VaultConsent::TERMS_VERSION, 'accepted_at' => now(), 'media_count' => 1]);
        Storage::disk('local')->put('vault/1/foto.jpg', 'conteudo-original');
        Storage::disk('local')->put('vault/1/foto-wm.jpg', 'conteudo-com-marca');

        $this->pack = VaultItem::query()->create(['title' => 'Ensaio praia', 'access_tier' => VaultAccessTier::Purchase, 'price_cents' => 4990, 'is_published' => true]);
        $this->media = VaultMedia::query()->create([
            'vault_item_id' => $this->pack->id, 'type' => 'image', 'storage_path' => 'vault/1/foto.jpg',
            'watermarked_path' => 'vault/1/foto-wm.jpg', 'mime' => 'image/jpeg', 'size_bytes' => 10, 'position' => 1,
            'vault_consent_id' => $consent->id,
        ]);
    });

    it('não mostra nada antes da confirmação de idade e barra menor', function () {
        $this->get(site('packs'))->assertRedirect(route('vault.gate'));
        $this->get(site('packs/'.$this->pack->id))->assertRedirect();

        $this->post(site('packs/idade'), ['birthdate' => '2010-01-01', 'accept' => '1'])->assertSessionHasErrors('birthdate');
        $this->post(site('packs/idade'), ['birthdate' => '1990-01-01'])->assertSessionHasErrors('accept');
        $this->get(site('packs'))->assertRedirect(route('vault.gate'));

        passAgeGate();
        $this->get(site('packs'))->assertOk()->assertSee('Ensaio praia')->assertSee('R$ 49,90');
    });

    it('grava a maioridade na ficha do cliente logado', function () {
        loginAsCustomer($this->customer);
        passAgeGate();

        $fresh = $this->customer->fresh();
        expect($fresh->birthdate->toDateString())->toBe('1990-05-10')
            ->and($fresh->age_verified_at)->not->toBeNull();
    });

    it('compra o pack e, pago, libera as mídias por link assinado', function () {
        passAgeGate();
        loginAsCustomer($this->customer);

        $this->get(site('packs/'.$this->pack->id))->assertOk()->assertSee('Conteúdo bloqueado')->assertDontSee('/packs/midia/');

        $this->post(site('packs/'.$this->pack->id.'/comprar'));
        payOrder(Order::query()->sole());

        expect(VaultGrant::query()->sole()->source)->toBe('purchase');

        $page = $this->get(site('packs/'.$this->pack->id))->assertOk()->assertSee('/packs/midia/', false);
        preg_match('#src="([^"]+/packs/midia/[^"]+)"#', $page->getContent(), $m);
        $url = html_entity_decode($m[1]);

        // Com marca d'água ligada, sai a cópia marcada.
        expect($this->get($url)->assertOk()->streamedContent())->toBe('conteudo-com-marca');

        // Sem assinatura, ou depois de 30 minutos, não abre.
        $this->get(strtok($url, '?'))->assertForbidden();
        $this->travel(31)->minutes();
        $this->get($url)->assertForbidden();
    });

    it('link de mídia de um cliente não serve para outro', function () {
        app(VaultAccess::class)->grant($this->customer, $this->pack, 'manual');
        $url = app(VaultAccess::class)->mediaUrl($this->media, $this->customer);

        $intruso = Customer::factory()->create();
        loginAsCustomer($intruso);

        $this->get($url)->assertForbidden();
    });

    it('pack VIP abre para assinante com acesso aos packs', function () {
        $this->pack->update(['access_tier' => VaultAccessTier::Vip]);
        $plan = VipPlan::query()->create(['name' => 'Ouro', 'price_cents' => 19900, 'period_days' => 30, 'vault_access' => true]);
        passAgeGate();
        loginAsCustomer($this->customer);

        $this->get(site('packs/'.$this->pack->id))->assertSee('exclusivo para assinantes VIP');

        app(VipMemberships::class)->subscribe($this->customer, $plan);
        $this->get(site('packs/'.$this->pack->id))->assertSee('/packs/midia/', false);
    });

    it('favorita e desfavorita', function () {
        passAgeGate();
        loginAsCustomer($this->customer);

        $this->post(site('packs/'.$this->pack->id.'/favoritar'));
        expect($this->pack->fresh()->favorites_count)->toBe(1);

        $this->post(site('packs/'.$this->pack->id.'/favoritar'));
        expect($this->pack->fresh()->favorites_count)->toBe(0);
    });
});

describe('packs no painel', function () {
    beforeEach(fn () => $this->actingAs($this->owner));

    it('exige a declaração e grava o consentimento a cada envio', function () {
        $item = VaultItem::query()->create(['title' => 'Novo', 'access_tier' => VaultAccessTier::Purchase, 'price_cents' => 3000]);

        $this->post(site("painel/packs/{$item->id}/midias"), [
            'files' => [UploadedFile::fake()->image('a.jpg', 800, 600)],
        ])->assertSessionHasErrors('consent');
        expect(VaultMedia::query()->count())->toBe(0);

        $this->post(site("painel/packs/{$item->id}/midias"), [
            'files' => [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->create('v.mp4', 500, 'video/mp4')],
            'consent' => '1',
        ], ['User-Agent' => 'Teste/1.0'])->assertSessionHasNoErrors();

        $consent = VaultConsent::query()->sole();
        expect($consent->user_id)->toBe($this->owner->id)
            ->and($consent->terms_version)->toBe(VaultConsent::TERMS_VERSION)
            ->and($consent->media_count)->toBe(2)
            ->and($consent->user_agent)->toBe('Teste/1.0');

        $image = VaultMedia::query()->where('type', 'image')->sole();
        $video = VaultMedia::query()->where('type', 'video')->sole();
        expect($image->vault_consent_id)->toBe($consent->id)
            ->and($video->vault_consent_id)->toBe($consent->id)
            ->and($image->watermarked_path)->not->toBeNull()
            ->and($item->fresh()->preview_media_id)->toBe($image->id);

        Storage::disk('local')->assertExists([$image->storage_path, $image->watermarked_path, $video->storage_path]);
        expect(Storage::disk('local')->get($image->watermarked_path))->not->toBe(Storage::disk('local')->get($image->storage_path));
    });

    it('recusa formato que não é imagem nem vídeo', function () {
        $item = VaultItem::query()->create(['title' => 'Novo', 'access_tier' => VaultAccessTier::Free]);

        $this->post(site("painel/packs/{$item->id}/midias"), [
            'files' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')],
            'consent' => '1',
        ])->assertSessionHasErrors('files.0');
    });

    it('só publica pack com mídia e exclui as mídias junto', function () {
        $this->post(site('painel/packs'), ['title' => 'Vazio', 'access_tier' => 'purchase', 'price' => '29.90'])->assertSessionHasNoErrors();
        $item = VaultItem::query()->sole();

        $this->put(site("painel/packs/{$item->id}"), ['title' => 'Vazio', 'access_tier' => 'purchase', 'price' => '29.90', 'is_published' => true])
            ->assertSessionHasErrors('is_published');

        $this->post(site("painel/packs/{$item->id}/midias"), ['files' => [UploadedFile::fake()->image('a.jpg')], 'consent' => '1']);
        $path = VaultMedia::query()->sole()->storage_path;

        $this->put(site("painel/packs/{$item->id}"), ['title' => 'Cheio', 'access_tier' => 'purchase', 'price' => '29.90', 'is_published' => true])
            ->assertSessionHasNoErrors();
        expect($item->fresh()->is_published)->toBeTrue();

        $this->delete(site("painel/packs/{$item->id}"));
        expect(VaultItem::query()->count())->toBe(0);
        Storage::disk('local')->assertMissing($path);
    });

    it('libera e remove acesso manualmente', function () {
        $item = VaultItem::query()->create(['title' => 'Pack', 'access_tier' => VaultAccessTier::Purchase, 'price_cents' => 3000]);

        $this->post(site("painel/packs/{$item->id}/acessos"), ['customer_id' => $this->customer->id])->assertSessionHasNoErrors();
        expect(VaultGrant::query()->sole()->source)->toBe('manual');

        $this->delete(site("painel/packs/{$item->id}/acessos/{$this->customer->id}"));
        expect(VaultGrant::query()->count())->toBe(0);
    });

    it('mostra as telas de pacotes, VIP e packs', function () {
        $this->get(site('painel/pacotes'))->assertOk();
        $this->get(site('painel/vip'))->assertOk();
        $this->get(site('painel/packs'))->assertOk();
    });
});

it('sem o módulo contratado, as vitrines não abrem', function () {
    $basic = TenantFactory::provisioned(slug: 'cris');
    app(CurrentTenant::class)->set($basic);

    $this->get(tenantUrl($basic, 'pacotes'))->assertForbidden();
    $this->get(tenantUrl($basic, 'packs'))->assertForbidden();
    $this->get(tenantUrl($basic, 'vip'))->assertForbidden();
})->skip(fn () => ! Tenant::query()->exists(), 'precisa de tenant');
