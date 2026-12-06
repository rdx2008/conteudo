<?php

use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\SchedulingSettings;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingStatus;
use App\Enums\ChargeStatus;
use App\Enums\OrderStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Service;
use App\Models\TenantPaymentSettings;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Critério de pronto da Fase 2: a profissional cola a chave sandbox dela e
| um agendamento pré-pago cai na conta dela de ponta a ponta.
| A API do Asaas é simulada; os testes conferem o formato das chamadas.
*/

// Montada em partes para o gitleaks não tratar a chave falsa como segredo.
define('SANDBOX_KEY', '$aact_'.'hmlg_'.str_repeat('0', 30).'teste1234');
const VALID_CPF = '52998224725';

beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));
    $this->owner = User::factory()->create();
    $this->tenant = agendaTenant(['prepay_required' => true], slug: 'ana');
    $this->tenant->members()->attach($this->owner->id, ['role' => 'owner']);
    $this->service = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 15000]);
});

/**
 * Asaas simulado. $overrides: "MÉTODO /caminho" => resposta.
 *
 * @param  array<string, mixed>  $overrides
 */
function fakeAsaas(array $overrides = []): void
{
    $defaults = [
        'GET /finance/balance' => Http::response(['balance' => 0]),
        'GET /myAccount/commercialInfo' => Http::response(['companyName' => 'Ana Terapias LTDA']),
        'GET /webhooks' => Http::response(['data' => []]),
        'POST /webhooks' => Http::response(['id' => 'wh_123']),
        'DELETE /webhooks/*' => Http::response(['deleted' => true]),
        'GET /customers' => Http::response(['data' => []]),
        'POST /customers' => Http::response(['id' => 'cus_123']),
        'POST /payments' => fn (HttpRequest $r) => Http::response([
            'id' => 'pay_'.strtolower($r['billingType']),
            'status' => 'PENDING',
            'invoiceUrl' => 'https://sandbox.asaas.com/i/'.strtolower($r['billingType']),
            'value' => $r['value'],
        ]),
        'GET /payments/*/pixQrCode' => Http::response(['encodedImage' => base64_encode('png'), 'payload' => '00020126pixcopiaecola', 'expirationDate' => '2026-12-01 23:59:59']),
        'DELETE /payments/*' => Http::response(['deleted' => true]),
    ];

    $routes = [...$defaults, ...$overrides];

    Http::fake(function (HttpRequest $request) use ($routes) {
        $path = preg_replace('#^https://api(-sandbox)?\.asaas\.com/v3#', '', strtok($request->url(), '?'));

        foreach ($routes as $route => $response) {
            [$method, $pattern] = explode(' ', $route, 2);

            if ($request->method() === $method && fnmatch($pattern, $path)) {
                return is_callable($response) ? $response($request) : $response;
            }
        }

        return Http::response(['errors' => [['description' => "Rota não simulada: {$request->method()} {$path}"]]], 404);
    });
}

function connectAsaas(array $attrs = []): TenantPaymentSettings
{
    return TenantPaymentSettings::query()->create([
        'asaas_api_key' => SANDBOX_KEY,
        'asaas_key_hint' => '1234',
        'environment' => 'sandbox',
        'webhook_id' => 'wh_123',
        'webhook_token' => 'token-do-webhook-da-ana-com-quarenta-caracteres',
        'validated_at' => now(),
        ...$attrs,
    ]);
}

function webhook(array $payload, string $token = 'token-do-webhook-da-ana-com-quarenta-caracteres'): TestResponse
{
    return test()->postJson(
        hostUrl('platform', 'webhooks/asaas/tenant/'.test()->tenant->id),
        $payload,
        ['asaas-access-token' => $token],
    );
}

function bookOnSite(string $time = '10:00'): TestResponse
{
    return test()->post(tenantUrl(test()->tenant, 'agendar'), [
        'service_id' => test()->service->id,
        'date' => '2026-12-03',
        'time' => $time,
        'name' => 'Carla Mendes',
        'email' => 'carla@exemplo.com',
        'phone' => '11999990000',
    ]);
}

describe('conexão da conta', function () {
    it('valida a chave, detecta o sandbox e registra o webhook', function () {
        fakeAsaas();

        $this->actingAs($this->owner)
            ->post(tenantUrl($this->tenant, 'painel/pagamentos/conta'), ['api_key' => SANDBOX_KEY])
            ->assertSessionHasNoErrors();

        $settings = TenantPaymentSettings::query()->sole();

        expect($settings->environment->value)->toBe('sandbox')
            ->and($settings->asaas_key_hint)->toBe('1234')
            ->and($settings->account_name)->toBe('Ana Terapias LTDA')
            ->and($settings->webhook_id)->toBe('wh_123')
            ->and($settings->canCharge())->toBeTrue()
            // Criptografada no banco.
            ->and(DB::table('tenant_payment_settings')->value('asaas_api_key'))->not->toContain('aact');

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST'
            && str_ends_with($r->url(), '/webhooks')
            && str_starts_with($r->url(), 'https://api-sandbox.asaas.com/v3')
            && $r->header('access_token')[0] === SANDBOX_KEY
            && $r['url'] === 'http://plataforma.test/webhooks/asaas/tenant/'.$this->tenant->id
            && $r['authToken'] === $settings->webhook_token
            && in_array('PAYMENT_RECEIVED', $r['events'], true));
    });

    it('recusa chave que o Asaas não aceita e não salva nada', function () {
        fakeAsaas(['GET /finance/balance' => Http::response(['errors' => [['description' => 'invalid']]], 401)]);

        $this->actingAs($this->owner)
            ->post(tenantUrl($this->tenant, 'painel/pagamentos/conta'), ['api_key' => SANDBOX_KEY])
            ->assertSessionHasErrors('api_key');

        expect(TenantPaymentSettings::query()->count())->toBe(0);
    });

    it('nunca envia a chave para a tela', function () {
        connectAsaas();

        $this->actingAs($this->owner)
            ->get(tenantUrl($this->tenant, 'painel/pagamentos'))
            ->assertOk()
            ->assertDontSee('aact_hmlg', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Painel/Payments/Index')
                ->where('account.keyHint', '1234')
                ->where('account.canCharge', true));
    });

    it('desconecta e remove o webhook da conta dela', function () {
        fakeAsaas();
        connectAsaas();

        $this->actingAs($this->owner)->delete(tenantUrl($this->tenant, 'painel/pagamentos/conta'));

        expect(TenantPaymentSettings::query()->sole()->isConnected())->toBeFalse();
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/webhooks/wh_123'));
    });
});

describe('agendamento pré-pago de ponta a ponta', function () {
    it('cliente agenda, paga com Pix e o webhook confirma', function () {
        fakeAsaas();
        connectAsaas();

        // 1. Agenda pelo site e cai no checkout.
        $response = bookOnSite();
        $order = Order::query()->sole();
        $response->assertRedirect(tenantUrl($this->tenant, 'checkout/'.$order->token));

        expect(Booking::query()->sole()->status)->toBe(BookingStatus::PendingPayment)
            ->and($order->total_cents)->toBe(15000);

        // 2. Informa o CPF e gera o Pix.
        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'pix', 'cpf' => '529.982.247-25'])
            ->assertRedirect(tenantUrl($this->tenant, 'checkout/'.$order->token));

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/customers') && $r['cpfCnpj'] === VALID_CPF && $r['notificationDisabled'] === true);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payments')
            && $r['customer'] === 'cus_123'
            && $r['billingType'] === 'PIX'
            && $r['value'] == 150.0
            && $r['externalReference'] === 'order:'.$order->id);

        $this->get(tenantUrl($this->tenant, 'checkout/'.$order->token))
            ->assertOk()
            ->assertSee('00020126pixcopiaecola')
            ->assertSee('data:image/png;base64', false);

        // 3. O Asaas avisa que o Pix caiu.
        webhook(['id' => 'evt_1', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_pix', 'status' => 'RECEIVED']])
            ->assertOk();

        $booking = Booking::query()->sole();

        expect($order->fresh()->status)->toBe(OrderStatus::Paid)
            ->and(Payment::query()->sole()->status)->toBe(ChargeStatus::Paid)
            ->and($booking->paid_cents)->toBe(15000)
            ->and($booking->status)->toBe(BookingStatus::Pending) // aguarda aprovação
            // O CPF foi só para o Asaas: a plataforma não guarda.
            ->and(Schema::hasColumn('tenant_customers', 'document'))->toBeFalse();

        $this->getJson(tenantUrl($this->tenant, 'checkout/'.$order->token.'/status'))->assertJson(['paid' => true]);
    });

    it('processa o mesmo aviso uma vez só', function () {
        fakeAsaas();
        connectAsaas();
        bookOnSite();
        $order = Order::query()->sole();
        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'pix', 'cpf' => VALID_CPF]);

        $payload = ['id' => 'evt_dup', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_pix', 'status' => 'RECEIVED']];
        webhook($payload)->assertOk();
        webhook($payload)->assertOk();

        expect(WebhookEvent::query()->count())->toBe(1)
            ->and(Booking::query()->sole()->history()->where('note', 'Pagamento registrado')->count())->toBe(1);
    });

    it('recusa aviso com token errado', function () {
        connectAsaas();

        webhook(['id' => 'evt_x', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_pix']], 'token-falso')
            ->assertUnauthorized();

        expect(WebhookEvent::query()->count())->toBe(0);
    });

    it('manda o cartão para a página segura do Asaas', function () {
        fakeAsaas();
        connectAsaas();
        bookOnSite();
        $order = Order::query()->sole();

        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'credit_card', 'cpf' => VALID_CPF])
            ->assertRedirect('https://sandbox.asaas.com/i/credit_card');

        Http::assertNotSent(fn (HttpRequest $r) => isset($r['creditCard']));
    });

    it('exige CPF válido', function () {
        fakeAsaas();
        connectAsaas();
        bookOnSite();
        $order = Order::query()->sole();

        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'pix', 'cpf' => '111.111.111-11'])
            ->assertSessionHasErrors(['payment' => 'CPF inválido. Confira os números.']);

        expect(Payment::query()->count())->toBe(0);
    });

    it('pede o CPF a cada cobrança nova e reaproveita o cliente que já existe no Asaas', function () {
        fakeAsaas(['GET /customers' => Http::response(['data' => [['id' => 'cus_antigo']]])]);
        connectAsaas();
        bookOnSite();
        $order = Order::query()->sole();

        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'credit_card'])
            ->assertSessionHasErrors(['payment' => 'Informe um CPF válido para gerar a cobrança.']);

        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'credit_card', 'cpf' => VALID_CPF]);

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/customers?') && str_contains($r->url(), 'cpfCnpj='.VALID_CPF));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payments') && $r['customer'] === 'cus_antigo');
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/customers'));
    });

    it('estrangeiro sem CPF paga no cartão como pagador estrangeiro do Asaas', function () {
        fakeAsaas();
        connectAsaas(['foreign_payers' => true]);
        bookOnSite();
        $order = Order::query()->sole();

        $this->get(tenantUrl($this->tenant, 'checkout/'.$order->token))
            ->assertOk()
            ->assertSee('Sou estrangeiro e não tenho CPF');

        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'credit_card', 'foreign' => '1'])
            ->assertRedirect('https://sandbox.asaas.com/i/credit_card');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/customers')
            && $r['foreignCustomer'] === true
            && ! isset($r['cpfCnpj']));
    });

    it('sem CPF não gera Pix nem cobra quando ela não aceita estrangeiro', function () {
        fakeAsaas();
        connectAsaas(['foreign_payers' => true]);
        bookOnSite();
        $order = Order::query()->sole();

        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'pix', 'foreign' => '1'])
            ->assertSessionHasErrors(['payment' => 'Sem CPF, o pagamento online é só no cartão.']);

        TenantPaymentSettings::query()->update(['foreign_payers' => false]);

        $this->get(tenantUrl($this->tenant, 'checkout/'.$order->token))->assertDontSee('Sou estrangeiro');
        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'credit_card', 'foreign' => '1'])
            ->assertSessionHasErrors('payment');

        expect(Payment::query()->count())->toBe(0);
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/customers'));
    });

    it('avisa com calma quando a conta Asaas não liberou pagador estrangeiro', function () {
        fakeAsaas(['POST /customers' => Http::response(['errors' => [['code' => 'invalid_cpfCnpj', 'description' => 'O CPF/CNPJ informado é inválido.']]], 400)]);
        connectAsaas(['foreign_payers' => true]);
        bookOnSite();
        $order = Order::query()->sole();

        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'credit_card', 'foreign' => '1'])
            ->assertSessionHasErrors(['payment' => 'Pagamento online sem CPF não está disponível. Fale com a profissional para pagar no atendimento.']);
    });

    it('expira o pedido junto com o agendamento e apaga a cobrança no Asaas', function () {
        fakeAsaas();
        connectAsaas();
        bookOnSite();
        $order = Order::query()->sole();
        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'pix', 'cpf' => VALID_CPF]);

        $this->travel(31)->minutes();
        app(CurrentTenant::class)->set($this->tenant);
        app(BookingService::class)->expireUnpaid();

        expect($order->fresh()->status)->toBe(OrderStatus::Canceled)
            ->and(Payment::query()->sole()->status)->toBe(ChargeStatus::Canceled);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/payments/pay_pix'));
    });

    it('transforma em crédito o pagamento que chega depois da expiração', function () {
        fakeAsaas(['DELETE /payments/*' => Http::response(['errors' => [['description' => 'já pago']]], 400)]);
        connectAsaas();
        bookOnSite();
        $order = Order::query()->sole();
        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'pix', 'cpf' => VALID_CPF]);

        $this->travel(31)->minutes();
        app(CurrentTenant::class)->set($this->tenant);
        app(BookingService::class)->expireUnpaid();

        webhook(['id' => 'evt_late', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_pix', 'status' => 'RECEIVED']])->assertOk();

        app(CurrentTenant::class)->set($this->tenant);
        $customer = Customer::query()->sole();

        expect(Booking::query()->sole()->status)->toBe(BookingStatus::Expired)
            ->and(app(Wallet::class)->balance($customer))->toBe(60);
    });

    it('bloqueia o checkout quando a chave é revogada e avisa no painel', function () {
        fakeAsaas(['POST /customers' => Http::response(['errors' => [['description' => 'unauthorized']]], 401)]);
        connectAsaas();
        bookOnSite();
        $order = Order::query()->sole();

        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'pix', 'cpf' => VALID_CPF])
            ->assertSessionHasErrors('payment');

        expect(TenantPaymentSettings::query()->sole()->canCharge())->toBeFalse();

        $this->get(tenantUrl($this->tenant, 'checkout/'.$order->token))->assertSee('indisponível');
    });

    it('sem conta conectada, segue o fluxo manual da Fase 1', function () {
        bookOnSite()->assertRedirect();

        $booking = Booking::query()->sole();

        expect(Order::query()->count())->toBe(0)
            ->and($booking->status)->toBe(BookingStatus::PendingPayment);
    });

    it('não processa cobrança de outra profissional', function () {
        fakeAsaas();
        connectAsaas();
        bookOnSite();
        $order = Order::query()->sole();
        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'pix', 'cpf' => VALID_CPF]);

        // Bia tem a própria conta e recebe, com o token dela, um aviso
        // sobre a cobrança da Ana.
        $bia = agendaTenant(slug: 'bia');
        connectAsaas(['webhook_token' => 'token-da-bia-com-quarenta-caracteres-aaaaaa']);

        $this->postJson(
            hostUrl('platform', 'webhooks/asaas/tenant/'.$bia->id),
            ['id' => 'evt_cross', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_pix', 'status' => 'RECEIVED']],
            ['asaas-access-token' => 'token-da-bia-com-quarenta-caracteres-aaaaaa'],
        )->assertOk();

        expect(Payment::query()->sole()->status)->toBe(ChargeStatus::Pending)
            ->and(WebhookEvent::query()->sole()->error)->toBe('Cobrança não criada pela plataforma.');
    });
});

it('mostra o botão Pagar agora no link quando a cobrança online está ligada', function () {
    SchedulingSettings::save($this->tenant, [...SchedulingSettings::DEFAULTS, 'prepay_required' => false]);
    connectAsaas();
    bookOnSite();
    $booking = Booking::query()->sole();

    $this->get(tenantUrl($this->tenant, 'reserva/'.$booking->manage_token))->assertSee('Pagar agora');

    $this->post(tenantUrl($this->tenant, 'reserva/'.$booking->manage_token.'/pagar'))
        ->assertRedirect(tenantUrl($this->tenant, 'checkout/'.Order::query()->sole()->token));
});
