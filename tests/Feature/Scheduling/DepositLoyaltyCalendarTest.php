<?php

use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\SchedulingSettings;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\LoyaltyStamp;
use App\Models\Order;
use App\Models\Service;
use App\Models\TenantPaymentSettings;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/*
| Sinal opcional no agendamento, cartão fidelidade, agenda no celular
| (.ics) e painel instalável como aplicativo.
*/

beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));
    $this->owner = User::factory()->create();
    $this->tenant = agendaTenant(slug: 'ana');
    $this->tenant->members()->attach($this->owner->id, ['role' => 'owner']);
    $this->service = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 15000]);
});

/** Asaas simulado com Pix, e a conta da profissional conectada. */
function depositAsaas(): void
{
    Http::fake(function (HttpRequest $request) {
        $path = preg_replace('#^https://api(-sandbox)?\.asaas\.com/v3#', '', strtok($request->url(), '?'));

        return match (true) {
            $request->method() === 'GET' && $path === '/customers' => Http::response(['data' => []]),
            $request->method() === 'POST' && $path === '/customers' => Http::response(['id' => 'cus_1']),
            $request->method() === 'POST' && $path === '/payments' => Http::response(['id' => 'pay_pix', 'status' => 'PENDING', 'value' => $request['value']]),
            str_ends_with($path, '/pixQrCode') => Http::response(['encodedImage' => base64_encode('png'), 'payload' => '000201pix']),
            $request->method() === 'DELETE' => Http::response(['deleted' => true]),
            default => Http::response([], 404),
        };
    });

    TenantPaymentSettings::query()->create([
        'asaas_api_key' => '$aact_'.'hmlg_'.str_repeat('0', 30).'teste9999',
        'asaas_key_hint' => '9999',
        'environment' => 'sandbox',
        'webhook_id' => 'wh_1',
        'webhook_token' => 'token-do-webhook-do-sinal-com-quarenta-chars',
        'validated_at' => now(),
    ]);
}

function bookWith(string $payNow): TestResponse
{
    return test()->post(tenantUrl(test()->tenant, 'agendar'), [
        'service_id' => test()->service->id,
        'date' => '2026-12-03',
        'time' => '10:00',
        'name' => 'Carla Mendes',
        'email' => 'carla@exemplo.com',
        'phone' => '11999990000',
        'pay_now' => $payNow,
    ]);
}

describe('sinal opcional', function () {
    beforeEach(function () {
        depositAsaas();
        SchedulingSettings::save($this->tenant, [...SchedulingSettings::for($this->tenant)->toArray(), 'deposit_enabled' => true, 'deposit_percent' => 30]);
    });

    it('oferece as três escolhas no formulário, com "no dia" marcado', function () {
        $this->get(tenantUrl($this->tenant, 'agendar?servico='.$this->service->id.'&data=2026-12-03&hora=10:00'))
            ->assertOk()
            ->assertSee('Como prefere pagar?')
            ->assertSee('Sinal de R$ 45,00 agora')
            ->assertSee('value="later" class="mt-1" checked', false);
    });

    it('sem escolher o sinal, agenda normalmente e não cria cobrança', function () {
        bookWith('later')->assertRedirect();

        $booking = Booking::query()->sole();
        expect(Order::query()->count())->toBe(0)
            ->and($booking->status)->toBe(BookingStatus::Pending);

        $this->get(tenantUrl($this->tenant, 'reserva/'.$booking->manage_token))
            ->assertSee('Pagar sinal · R$ 45,00')
            ->assertSee('Opcional');
    });

    it('paga só o sinal e o restante fica para o dia', function () {
        bookWith('deposit')->assertRedirectContains('/checkout/');

        $order = Order::query()->sole();
        expect($order->total_cents)->toBe(4500)
            ->and($order->items->sole()->meta)->toBe(['deposit' => true]);

        $this->post(tenantUrl($this->tenant, 'checkout/'.$order->token), ['method' => 'pix', 'cpf' => '52998224725'])->assertRedirect();

        $this->postJson(hostUrl('platform', 'webhooks/asaas/tenant/'.$this->tenant->id), [
            'id' => 'evt_sinal', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_pix', 'status' => 'RECEIVED'],
        ], ['asaas-access-token' => 'token-do-webhook-do-sinal-com-quarenta-chars'])->assertOk();

        $booking = Booking::query()->sole();
        expect($booking->paid_cents)->toBe(4500)
            ->and($booking->payment_status)->toBe(PaymentStatus::Unpaid)
            ->and($booking->status)->toBe(BookingStatus::Pending)
            ->and($order->fresh()->status)->toBe(OrderStatus::Paid);

        $this->get(tenantUrl($this->tenant, 'reserva/'.$booking->manage_token))
            ->assertSee('Sinal pago')
            ->assertSee('Pagar o restante · R$ 105,00');
    });

    it('trocar de sinal para pagar tudo cancela o pedido do sinal', function () {
        bookWith('deposit');
        $booking = Booking::query()->sole();

        $this->post(tenantUrl($this->tenant, 'reserva/'.$booking->manage_token.'/pagar'))->assertRedirectContains('/checkout/');

        expect(Order::query()->where('status', OrderStatus::Open)->sole()->total_cents)->toBe(15000)
            ->and(Order::query()->where('status', OrderStatus::Canceled)->count())->toBe(1);
    });

    it('com o sinal desligado, a escolha é ignorada e não trava o agendamento', function () {
        SchedulingSettings::save($this->tenant, [...SchedulingSettings::for($this->tenant)->toArray(), 'deposit_enabled' => false]);

        bookWith('deposit')->assertRedirectContains('/reserva/');
        expect(Order::query()->count())->toBe(0);
    });

    it('com pagamento antecipado obrigatório, o sinal não aparece', function () {
        SchedulingSettings::save($this->tenant, [...SchedulingSettings::for($this->tenant)->toArray(), 'prepay_required' => true]);

        $this->get(tenantUrl($this->tenant, 'agendar?servico='.$this->service->id.'&data=2026-12-03&hora=10:00'))
            ->assertDontSee('Como prefere pagar?');
    });
});

describe('cartão fidelidade', function () {
    function loyaltyComplete(Customer $customer, string $when): Booking
    {
        $service = test()->service;
        $booking = app(BookingService::class)->create($customer, $service, local($when), BookingSource::Panel);
        test()->travelTo(local($when)->addMinutes(61));
        app(BookingService::class)->complete($booking);
        test()->travelTo(local('2026-12-01 10:00'));

        return $booking;
    }

    it('dá o presente ao completar o cartão e recomeça', function () {
        SchedulingSettings::save($this->tenant, [...SchedulingSettings::for($this->tenant)->toArray(), 'loyalty_enabled' => true, 'loyalty_visits' => 2, 'loyalty_reward_minutes' => 60]);
        $customer = Customer::factory()->create();

        loyaltyComplete($customer, '2026-12-02 10:00');
        expect(app(Wallet::class)->balance($customer))->toBe(0)
            ->and(LoyaltyStamp::query()->whereNull('wallet_lot_id')->count())->toBe(1);

        loyaltyComplete($customer, '2026-12-03 10:00');
        expect(app(Wallet::class)->balance($customer))->toBe(60)
            ->and(LoyaltyStamp::query()->whereNull('wallet_lot_id')->count())->toBe(0);

        loyaltyComplete($customer, '2026-12-04 10:00');
        expect(LoyaltyStamp::query()->whereNull('wallet_lot_id')->count())->toBe(1);
    });

    it('desligada, não conta selos', function () {
        loyaltyComplete(Customer::factory()->create(), '2026-12-02 10:00');

        expect(LoyaltyStamp::query()->count())->toBe(0);
    });

    it('mostra o cartão na conta da cliente', function () {
        SchedulingSettings::save($this->tenant, [...SchedulingSettings::for($this->tenant)->toArray(), 'loyalty_enabled' => true, 'loyalty_visits' => 5]);
        $customer = Customer::factory()->create();
        loyaltyComplete($customer, '2026-12-02 10:00');

        $this->withSession(['customer.'.$this->tenant->id => $customer->id])
            ->get(tenantUrl($this->tenant, 'conta'))
            ->assertOk()
            ->assertSee('Cartão fidelidade')
            ->assertSee('Faltam 4 atendimentos');
    });
});

describe('agenda no celular', function () {
    it('ativa o link e entrega o .ics com os atendimentos', function () {
        $customer = Customer::factory()->create(['name' => 'Carla Mendes']);
        app(BookingService::class)->create($customer, $this->service, local('2026-12-02 10:00'), BookingSource::Panel);

        $this->actingAs($this->owner)->post(tenantUrl($this->tenant, 'painel/agenda/calendario'))->assertRedirect();
        $token = $this->tenant->fresh()->calendar_token;
        expect($token)->toHaveLength(40);

        $this->get(tenantUrl($this->tenant, 'calendario/'.$token.'.ics'))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertSee('BEGIN:VEVENT', false)
            ->assertSee('SUMMARY:Relaxante · Carla', false)
            ->assertSee('DTSTART:20261202T130000Z', false);
    });

    it('recusa link errado e link desativado', function () {
        $this->actingAs($this->owner)->post(tenantUrl($this->tenant, 'painel/agenda/calendario'));
        $token = $this->tenant->fresh()->calendar_token;

        $this->get(tenantUrl($this->tenant, 'calendario/'.str_repeat('a', 40).'.ics'))->assertNotFound();

        $this->actingAs($this->owner)->post(tenantUrl($this->tenant, 'painel/agenda/calendario'), ['disable' => 1]);
        $this->get(tenantUrl($this->tenant, 'calendario/'.$token.'.ics'))->assertNotFound();
    });
});

it('o painel aponta o manifesto do aplicativo', function () {
    $this->actingAs($this->owner)->get(tenantUrl($this->tenant, 'painel'))
        ->assertSee('/painel-app/manifest.webmanifest', false);

    $manifest = json_decode((string) file_get_contents(public_path('painel-app/manifest.webmanifest')), true);
    expect($manifest['start_url'])->toStartWith('/painel')
        ->and($manifest['display'])->toBe('standalone');
});
