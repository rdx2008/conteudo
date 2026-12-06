<?php

use App\Domains\Monetization\CustomerAuth;
use App\Domains\Payments\Checkout;
use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\SchedulingException;
use App\Domains\Scheduling\SchedulingSettings;
use App\Domains\Scheduling\Wallet;
use App\Domains\Video\Jitsi;
use App\Domains\Video\VideoPackSales;
use App\Domains\Video\VideoSessions;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\ChargeStatus;
use App\Enums\Module;
use App\Enums\PaymentMethod;
use App\Enums\VideoSessionStatus;
use App\Enums\WalletEntryType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Service;
use App\Models\TenantPaymentSettings;
use App\Models\User;
use App\Models\VideoPack;
use App\Models\VideoSession;
use App\Models\WalletEntry;
use App\Models\WorkingHour;
use App\Support\Tenancy\CurrentTenant;
use Database\Factories\TenantFactory;
use Illuminate\Support\Facades\Mail;

/*
| Critério de pronto da Fase 6: sessão de 30 min cobra e devolve minutos
| corretamente nos 6 encerramentos possíveis.
| Hoje (São Paulo): terça, 01/12/2026, 10:00. Sessões às 14:00.
*/

const JITSI_SECRET = 'segredo-de-teste-do-jitsi-com-32-bytes-ou-mais';

beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));
    Mail::fake();

    config([
        'services.jitsi.url' => 'https://jitsi.test',
        'services.jitsi.app_id' => 'mbp-teste',
        'services.jitsi.app_secret' => JITSI_SECRET,
    ]);
    app()->forgetInstance(Jitsi::class);

    $plan = Plan::factory()->withModules([Module::Scheduling, Module::Bio, Module::Streaming])->create();
    $this->owner = User::factory()->create(['name' => 'Ana']);
    $this->tenant = TenantFactory::provisioned(plan: $plan, slug: 'ana', owner: $this->owner);
    $this->tenant->members()->syncWithoutDetaching([$this->owner->id => ['role' => 'owner']]);
    app(CurrentTenant::class)->set($this->tenant);

    foreach (range(1, 6) as $weekday) {
        WorkingHour::query()->create(['weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '18:00']);
    }
    SchedulingSettings::save($this->tenant, SchedulingSettings::DEFAULTS);

    $this->video = Service::factory()->create(['name' => 'Vídeo 30', 'duration_minutes' => 30, 'price_cents' => 9000, 'is_video' => true, 'video_duration' => 30]);
    $this->customer = Customer::factory()->create(['name' => 'Carla', 'email' => 'carla@exemplo.com']);
    $this->pack = VideoPack::query()->create(['name' => '1 hora', 'minutes' => 60, 'price_cents' => 18000]);
    app(VideoPackSales::class)->grant($this->customer, $this->pack);
});

function videoBalance(): int
{
    return app(Wallet::class)->balance(test()->customer, Wallet::KIND_VIDEO);
}

/** Sessão de 30 min às 14:00, confirmada. */
function videoSession(string $when = '2026-12-01 14:00'): VideoSession
{
    $booking = app(BookingService::class)->create(test()->customer, test()->video, local($when), BookingSource::Panel);

    return VideoSession::query()->where('booking_id', $booking->id)->sole();
}

/** Os dois entram às 14:00 e a sessão começa. */
function startedSession(): VideoSession
{
    $session = videoSession();
    test()->travelTo(local('2026-12-01 14:00'));
    $sessions = app(VideoSessions::class);
    $sessions->join($session, 'pro');

    return $sessions->join($session, 'client');
}

describe('agendamento', function () {
    it('reserva os minutos e cria a sessão com sala única', function () {
        $session = videoSession();

        expect($session->status)->toBe(VideoSessionStatus::Scheduled)
            ->and($session->minutes_reserved)->toBe(30)
            ->and($session->price_per_minute_cents)->toBe(300)
            ->and($session->room_name)->toStartWith('mbp-'.$this->tenant->id.'-')
            ->and(videoBalance())->toBe(30);
    });

    it('bloqueia sem minutos suficientes', function () {
        $poor = Customer::factory()->create();

        expect(fn () => app(BookingService::class)->create($poor, $this->video, local('2026-12-01 14:00'), BookingSource::Panel))
            ->toThrow(SchedulingException::class, 'Saldo de minutos de vídeo insuficiente.');
        expect(VideoSession::query()->count())->toBe(0);
    });

    it('não mistura minutos de vídeo com créditos de horas', function () {
        app(Wallet::class)->grant($this->customer, 600, null, 'teste');
        $this->customer->refresh();

        expect(app(Wallet::class)->balance($this->customer))->toBe(600)
            ->and(videoBalance())->toBe(60);
    });

    it('cancelar o agendamento devolve tudo e fecha a sessão', function () {
        $session = videoSession();
        app(BookingService::class)->cancel($session->booking, $this->owner->id, byCustomer: false);

        expect($session->fresh()->status)->toBe(VideoSessionStatus::Cancelled)
            ->and(videoBalance())->toBe(60);
    });

    it('remarcar move a sessão junto', function () {
        $session = videoSession();
        app(BookingService::class)->reschedule($session->booking, local('2026-12-02 15:00'), $this->owner->id, byCustomer: false);

        expect($session->fresh()->scheduled_start->equalTo(local('2026-12-02 15:00')))->toBeTrue();
    });

    it('cliente logado agenda pelo site; sem login, não', function () {
        $this->post(tenantUrl($this->tenant, 'agendar'), [
            'service_id' => $this->video->id, 'date' => '2026-12-03', 'time' => '10:00',
            'name' => 'Carla', 'email' => 'carla@exemplo.com', 'phone' => '11999990000',
        ])->assertSessionHasErrors('booking');

        $this->post(app(CustomerAuth::class)->loginUrl($this->customer));
        $this->post(tenantUrl($this->tenant, 'agendar'), [
            'service_id' => $this->video->id, 'date' => '2026-12-03', 'time' => '10:00',
        ])->assertSessionHasNoErrors();

        expect(VideoSession::query()->count())->toBe(1)->and(videoBalance())->toBe(30);
    });
});

describe('os 6 encerramentos de uma sessão de 30 min', function () {
    it('1. termina no tempo: cobra 30, devolve 0', function () {
        $session = startedSession();
        $this->travelTo(local('2026-12-01 14:30'));
        $session = app(VideoSessions::class)->tick($session);

        expect($session->status)->toBe(VideoSessionStatus::Ended)
            ->and($session->minutes_consumed)->toBe(30)
            ->and($session->minutes_refunded)->toBe(0)
            ->and($session->booking->fresh()->status)->toBe(BookingStatus::Completed)
            ->and(videoBalance())->toBe(30);
    });

    it('2. profissional encerra aos 20 min: cobra 15, devolve 15', function () {
        $session = startedSession();
        $this->travelTo(local('2026-12-01 14:20'));
        $session = app(VideoSessions::class)->end($session, 'pro');

        expect($session->status)->toBe(VideoSessionStatus::EndedByPro)
            ->and($session->minutes_consumed)->toBe(15)
            ->and($session->minutes_refunded)->toBe(15)
            ->and(videoBalance())->toBe(45);
    });

    it('3. cliente encerra aos 8 min: paga o 1º bloco', function () {
        $session = startedSession();
        $this->travelTo(local('2026-12-01 14:08'));
        $session = app(VideoSessions::class)->end($session, 'client');

        expect($session->status)->toBe(VideoSessionStatus::EndedByClient)
            ->and($session->minutes_consumed)->toBe(15)
            ->and($session->minutes_refunded)->toBe(15)
            ->and(videoBalance())->toBe(45);
    });

    it('4. reserva acaba antes do próximo bloco: encerra por falta de minutos', function () {
        $session = startedSession();

        // Metade da reserva devolvida por fora: sobra só 1 bloco.
        $entry = WalletEntry::query()->where('booking_id', $session->booking_id)->where('type', WalletEntryType::Reserve)->firstOrFail();
        WalletEntry::query()->create([
            'customer_id' => $entry->customer_id, 'lot_id' => $entry->lot_id, 'kind' => $entry->kind,
            'type' => WalletEntryType::Release, 'minutes' => 15, 'booking_id' => $session->booking_id, 'note' => 'ajuste',
        ]);

        $this->travelTo(local('2026-12-01 14:15'));
        $session = app(VideoSessions::class)->tick($session);

        expect($session->status)->toBe(VideoSessionStatus::EndedNoCredit)
            ->and($session->minutes_consumed)->toBe(15)
            ->and($session->minutes_refunded)->toBe(0)
            ->and(videoBalance())->toBe(45);
    });

    it('5. profissional não aparece: cancela e devolve tudo', function () {
        $session = videoSession();
        $this->travelTo(local('2026-12-01 14:00'));
        app(VideoSessions::class)->join($session, 'client');

        $this->travelTo(local('2026-12-01 14:06'));
        $this->artisan('video:tick')->assertSuccessful();

        $session->refresh();
        expect($session->status)->toBe(VideoSessionStatus::CancelledNoPro)
            ->and($session->minutes_consumed)->toBe(0)
            ->and($session->minutes_refunded)->toBe(30)
            ->and($session->booking->status)->toBe(BookingStatus::Cancelled)
            ->and(videoBalance())->toBe(60);
    });

    it('6. cliente não aparece: cobra 1 bloco e marca falta', function () {
        $session = videoSession();
        $this->travelTo(local('2026-12-01 14:00'));
        app(VideoSessions::class)->join($session, 'pro');

        $this->travelTo(local('2026-12-01 14:06'));
        $this->artisan('video:tick')->assertSuccessful();

        $session->refresh();
        expect($session->status)->toBe(VideoSessionStatus::CancelledNoClient)
            ->and($session->minutes_consumed)->toBe(15)
            ->and($session->minutes_refunded)->toBe(15)
            ->and($session->booking->status)->toBe(BookingStatus::NoShow)
            ->and(videoBalance())->toBe(45);
    });

    it('queda dos dois por mais de 2 min encerra cobrando os blocos fechados', function () {
        $session = startedSession();
        $this->travelTo(local('2026-12-01 14:16'));
        app(VideoSessions::class)->heartbeat($session, 'pro');

        $this->travelTo(local('2026-12-01 14:19'));
        $this->artisan('video:tick')->assertSuccessful();

        $session->refresh();
        expect($session->status)->toBe(VideoSessionStatus::Ended)
            ->and($session->minutes_consumed)->toBe(15)
            ->and(videoBalance())->toBe(45);
    });

    it('encerrar duas vezes não cobra em dobro', function () {
        $session = startedSession();
        $this->travelTo(local('2026-12-01 14:20'));
        $sessions = app(VideoSessions::class);
        $sessions->end($session, 'pro');
        $sessions->end($session->fresh(), 'client');
        $sessions->tick($session->fresh());

        expect($session->fresh()->minutes_consumed)->toBe(15)->and(videoBalance())->toBe(45);
    });
});

describe('sala', function () {
    it('só abre para a profissional e para o próprio cliente', function () {
        $session = videoSession();
        $url = tenantUrl($this->tenant, 'sala/'.$session->id);

        $this->get($url)->assertRedirect(tenantUrl($this->tenant, 'conta/entrar'));

        $other = Customer::factory()->create();
        $this->post(app(CustomerAuth::class)->loginUrl($other));
        $this->get($url)->assertRedirect(tenantUrl($this->tenant, 'conta/entrar'));
        $this->postJson($url.'/entrar')->assertForbidden();
    });

    it('antes do horário mostra quando abre; na hora, entrega o JWT da sala', function () {
        $session = videoSession();
        $url = tenantUrl($this->tenant, 'sala/'.$session->id);
        $this->post(app(CustomerAuth::class)->loginUrl($this->customer));

        $this->get($url)->assertOk()->assertSee('A sala abre')->assertSee('13:55')->assertDontSee('external_api.js');

        $this->travelTo(local('2026-12-01 13:56'));
        $page = $this->get($url)->assertOk()->assertSee('https://jitsi.test/external_api.js');

        preg_match('/jwt: "([^"]+)"/', $page->getContent(), $m);
        [$head, $body, $sig] = explode('.', $m[1]);
        $payload = json_decode(base64_decode(strtr($body, '-_', '+/')), true);

        expect(hash_equals(rtrim(strtr(base64_encode(hash_hmac('sha256', "$head.$body", JITSI_SECRET, true)), '+/', '-_'), '='), $sig))->toBeTrue()
            ->and($payload['room'])->toBe($session->room_name)
            ->and($payload['iss'])->toBe('mbp-teste')
            ->and($payload['moderator'])->toBeFalse()
            ->and($payload['context']['user']['name'])->toBe('Carla');
    });

    it('a profissional entra como moderadora; com os dois, a sessão começa', function () {
        $session = videoSession();
        $url = tenantUrl($this->tenant, 'sala/'.$session->id);
        $this->travelTo(local('2026-12-01 14:00'));

        $this->actingAs($this->owner);
        $page = $this->get($url)->assertOk();
        preg_match('/jwt: "([^"]+)"/', $page->getContent(), $m);
        $payload = json_decode(base64_decode(strtr(explode('.', $m[1])[1], '-_', '+/')), true);
        expect($payload['moderator'])->toBeTrue();

        $this->postJson($url.'/entrar')->assertOk()->assertJson(['proIn' => true, 'started' => false]);

        app(VideoSessions::class)->join($session, 'client');
        $this->travelTo(local('2026-12-01 14:16'));
        $this->postJson($url.'/pulso')->assertOk()->assertJson(['started' => true, 'chargedSoFar' => 15]);

        $this->postJson($url.'/encerrar')->assertOk()->assertJson(['ended' => true, 'consumed' => 15, 'refunded' => 15]);
    });

    it('sala fechada para agendamento ainda não aprovado', function () {
        $booking = app(BookingService::class)->create($this->customer, $this->video, local('2026-12-01 14:00'), BookingSource::Site);
        expect($booking->status)->toBe(BookingStatus::Pending);

        $this->travelTo(local('2026-12-01 14:00'));
        $session = VideoSession::query()->sole();

        expect(app(VideoSessions::class)->canJoin($session))->toBeFalse();
    });
});

describe('pacotes de minutos', function () {
    it('compra pelo site e, paga, vira minutos de vídeo', function () {
        TenantPaymentSettings::query()->create([
            'asaas_api_key' => '$aact_'.'hmlg_'.str_repeat('0', 30).'video00001',
            'asaas_key_hint' => '0001', 'environment' => 'sandbox', 'webhook_id' => 'wh', 'validated_at' => now(),
            'webhook_token' => 'token-do-webhook-da-ana-com-quarenta-caracteres',
        ]);

        $this->get(tenantUrl($this->tenant, 'video'))->assertOk()->assertSee('1 hora')->assertSee('R$ 180,00');

        $this->post(tenantUrl($this->tenant, 'video/pacotes/'.$this->pack->id.'/comprar'), [
            'name' => 'Carla', 'email' => 'carla@exemplo.com', 'phone' => '11999990000',
        ]);

        $order = Order::query()->sole();
        $payment = $order->payments()->create([
            'gateway' => 'asaas', 'environment' => 'sandbox', 'gateway_charge_id' => 'pay_v1',
            'method' => PaymentMethod::Pix, 'amount_cents' => $order->total_cents, 'status' => ChargeStatus::Pending,
        ]);
        app(Checkout::class)->markPaid($payment);

        expect(videoBalance())->toBe(120);
    });

    it('a profissional cria pacote e concede minutos', function () {
        $this->actingAs($this->owner);

        $this->post(tenantUrl($this->tenant, 'painel/video/pacotes'), ['name' => '30 min', 'minutes' => 30, 'price' => '99.90', 'validity_days' => 60])
            ->assertSessionHasNoErrors();
        $pack = VideoPack::query()->where('name', '30 min')->sole();

        $this->post(tenantUrl($this->tenant, 'painel/video/conceder'), ['customer_id' => $this->customer->id, 'video_pack_id' => $pack->id])
            ->assertSessionHasNoErrors();

        expect(videoBalance())->toBe(90);
        $this->get(tenantUrl($this->tenant, 'painel/video'))->assertOk();
    });

    it('serviço de vídeo só aceita 15 ou 30 minutos', function () {
        $this->actingAs($this->owner)
            ->post(tenantUrl($this->tenant, 'painel/servicos'), ['name' => 'Vídeo longo', 'price' => '50', 'duration_minutes' => 60, 'is_video' => true])
            ->assertSessionHasErrors('duration_minutes');
    });
});
