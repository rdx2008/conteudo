<?php

use App\Domains\Messaging\Engagement;
use App\Domains\Messaging\Evolution\EvolutionClient;
use App\Domains\Messaging\MessagingSettings;
use App\Domains\Scheduling\BookingService;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Mail\NoticeMail;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\MessageTemplate;
use App\Models\Service;
use App\Models\User;
use App\Models\WhatsAppInstance;
use App\Support\Phone;
use Database\Factories\TenantFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Critério de pronto da Fase 4: todas as mensagens do legado disparam
| pelos eventos novos, pelo WhatsApp da profissional (clientes), pelo da
| agência (profissional) ou por e-mail quando não há WhatsApp.
| A Evolution API é simulada; os testes conferem as chamadas.
*/

beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));

    config([
        'services.evolution.url' => 'https://evo.test',
        'services.evolution.key' => 'chave-global-de-teste',
        'services.evolution.platform_instance' => 'agencia',
        'services.evolution.instance_prefix' => 'mbp',
    ]);
    app()->forgetInstance(EvolutionClient::class);

    Mail::fake();

    // Um único fake; evolutionRoutes() troca as respostas no meio do teste.
    evolutionRoutes();
    Http::fake(function (HttpRequest $request) {
        $path = str_replace('https://evo.test', '', strtok($request->url(), '?'));

        foreach (test()->evolution as $route => $response) {
            [$method, $pattern] = explode(' ', $route, 2);

            if ($request->method() === $method && fnmatch($pattern, $path)) {
                return is_callable($response) ? $response($request) : $response;
            }
        }

        return Http::response(['message' => "não simulado: {$path}"], 404);
    });

    $this->owner = User::factory()->create(['email' => 'ana@exemplo.com']);
    $this->tenant = agendaTenant(slug: 'ana');
    $this->tenant->forceFill(['whatsapp' => '11988887777', 'owner_user_id' => $this->owner->id])->save();
    $this->tenant->members()->attach($this->owner->id, ['role' => 'owner']);
    $this->service = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 15000]);
    $this->customer = Customer::factory()->create(['name' => 'Carla', 'phone' => '(11) 99999-0000', 'email' => 'carla@exemplo.com']);
});

/**
 * Respostas da Evolution simulada. $overrides: "MÉTODO /caminho" => resposta.
 *
 * @param  array<string, mixed>  $overrides
 */
function evolutionRoutes(array $overrides = []): void
{
    test()->evolution = [
        'POST /message/sendText/*' => Http::response(['key' => ['id' => 'msg1'], 'status' => 'PENDING'], 201),
        'POST /instance/create' => Http::response(['instance' => ['instanceName' => 'mbp-t1'], 'hash' => 'token-da-instancia'], 201),
        'GET /instance/connect/*' => Http::response(['base64' => 'data:image/png;base64,QR', 'pairingCode' => 'ABCD1234', 'code' => '2@xyz']),
        'GET /instance/connectionState/*' => Http::response(['instance' => ['instanceName' => 'mbp-t1', 'state' => 'open']]),
        'GET /instance/fetchInstances' => Http::response([['name' => 'mbp-t1', 'ownerJid' => '5511977776666@s.whatsapp.net']]),
        'DELETE /instance/logout/*' => Http::response(['status' => 'SUCCESS']),
        ...$overrides,
    ];
}

function connectWhatsApp(): WhatsAppInstance
{
    return WhatsAppInstance::query()->create(['instance_name' => 'mbp-t'.test()->tenant->id, 'state' => 'open']);
}

/** @return list<array{instance: string, number: string, text: string}> */
function sentWhatsApp(): array
{
    return Http::recorded()
        ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/message/sendText/'))
        ->map(fn (array $pair) => [
            'instance' => basename($pair[0]->url()),
            'number' => $pair[0]['number'],
            'text' => $pair[0]['text'],
        ])
        ->values()
        ->all();
}

function bookFor(string $when = '2026-12-03 10:00', BookingSource $source = BookingSource::Site): Booking
{
    return app(BookingService::class)->create(test()->customer, test()->service, local($when), $source);
}

describe('agenda', function () {
    it('avisa o cliente pelo WhatsApp dela e a profissional pelo da agência', function () {
        connectWhatsApp();

        $booking = bookFor();

        $sent = sentWhatsApp();
        expect($sent)->toHaveCount(2);

        $customer = collect($sent)->firstWhere('number', '5511999990000');
        expect($customer['instance'])->toBe('mbp-t'.$this->tenant->id)
            ->and($customer['text'])->toContain('Agendamento Recebido')
            ->and($customer['text'])->toContain('Olá, Carla')
            ->and($customer['text'])->toContain('qui, 03/12 às 10:00')
            ->and($customer['text'])->toContain('/reserva/'.$booking->manage_token);

        $professional = collect($sent)->firstWhere('number', '5511988887777');
        expect($professional['instance'])->toBe('agencia')
            ->and($professional['text'])->toContain('Novo Agendamento #'.$booking->id)
            ->and($professional['text'])->toContain('R$ 150,00');

        expect(MessageLog::query()->where('status', MessageStatus::Sent)->count())->toBe(2);
    });

    it('sem WhatsApp conectado, avisa o cliente por e-mail', function () {
        bookFor();

        $log = MessageLog::query()->where('audience', 'customer')->sole();
        expect($log->channel)->toBe(MessageChannel::Mail)
            ->and($log->recipient)->toBe('carla@exemplo.com')
            ->and($log->status)->toBe(MessageStatus::Sent);

        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo('carla@exemplo.com')
            && str_contains($mail->subjectLine, 'Agendamento recebido'));
    });

    it('cai para o e-mail quando o número não tem WhatsApp', function () {
        evolutionRoutes(['POST /message/sendText/*' => Http::response(['response' => ['message' => [['exists' => false, 'number' => '5511999990000']]]], 400)]);
        connectWhatsApp();

        bookFor();

        $failed = MessageLog::query()->where('audience', 'customer')->where('channel', 'whatsapp')->sole();
        expect($failed->status)->toBe(MessageStatus::Failed)
            ->and($failed->error)->toContain('HTTP 400');

        $mail = MessageLog::query()->where('audience', 'customer')->where('channel', 'mail')->sole();
        expect($mail->status)->toBe(MessageStatus::Sent)
            ->and($mail->subject_type)->toBe('booking');
    });

    it('dispara as mensagens de cada mudança de estado', function () {
        connectWhatsApp();
        $service = app(BookingService::class);

        $approved = bookFor('2026-12-03 10:00');
        $service->approve($approved);

        $rejected = bookFor('2026-12-03 14:00');
        $service->reject($rejected, reason: 'Agenda cheia');

        $cancelled = bookFor('2026-12-04 10:00');
        $service->cancel($cancelled, null, byCustomer: true);

        $proposed = bookFor('2026-12-04 14:00');
        $service->propose($proposed, local('2026-12-05 15:00'));

        $events = MessageLog::query()->pluck('event')->all();

        expect($events)->toContain('booking.confirmed.customer')
            ->toContain('booking.rejected.customer')
            ->toContain('booking.cancelled.customer')
            ->toContain('booking.cancelled.professional')
            ->toContain('booking.proposed.customer');

        $proposal = MessageLog::query()->where('event', 'booking.proposed.customer')->sole();
        expect($proposal->body)->toContain('sáb, 05/12 às 15:00');
    });

    it('não avisa a profissional do agendamento que ela mesma criou', function () {
        connectWhatsApp();

        bookFor(source: BookingSource::Panel);

        expect(MessageLog::query()->pluck('event')->all())->toBe(['booking.confirmed.customer']);
    });

    it('respeita os avisos desligados', function () {
        connectWhatsApp();
        MessagingSettings::save($this->tenant, ['notify_customer' => false, 'notify_professional' => false]);

        bookFor();

        expect(MessageLog::query()->count())->toBe(0);
    });

    it('usa o texto editado pela profissional', function () {
        connectWhatsApp();
        MessageTemplate::query()->create(['key' => 'booking.created.customer', 'body' => 'Oi {cliente}, anotei {servico} em {data}.']);

        bookFor();

        expect(collect(sentWhatsApp())->firstWhere('number', '5511999990000')['text'])
            ->toBe('Oi Carla, anotei Relaxante em qui, 03/12.');
    });

    it('registra como não enviada quando não há canal', function () {
        $this->customer->update(['email' => null]);

        bookFor();

        $log = MessageLog::query()->where('audience', 'customer')->sole();
        expect($log->status)->toBe(MessageStatus::Skipped);
    });
});

describe('lembrete e confirmação de presença', function () {
    it('envia o lembrete uma vez, com link de confirmação', function () {
        connectWhatsApp();
        $booking = bookFor('2026-12-02 09:00');
        app(BookingService::class)->approve($booking);
        $far = bookFor('2026-12-05 10:00');
        app(BookingService::class)->approve($far);
        MessageLog::query()->delete();

        $this->artisan('messaging:reminders')->assertSuccessful();
        $this->artisan('messaging:reminders')->assertSuccessful();

        $reminder = MessageLog::query()->where('event', 'booking.reminder.customer')->sole();
        expect($reminder->subject_id)->toBe($booking->id)
            ->and($reminder->body)->toContain('/confirmar/'.$booking->manage_token)
            ->and($booking->fresh()->reminder_sent_at)->not->toBeNull()
            ->and($far->fresh()->reminder_sent_at)->toBeNull();
    });

    it('não envia lembrete com o recurso desligado', function () {
        $booking = bookFor('2026-12-02 09:00');
        app(BookingService::class)->approve($booking);
        MessagingSettings::save($this->tenant, ['reminder_hours' => 0]);

        expect(app(Engagement::class)->sendReminders($this->tenant->refresh()))->toBe(0);
    });

    it('confirma a presença só no POST e avisa a profissional', function () {
        $booking = bookFor('2026-12-02 09:00');
        app(BookingService::class)->approve($booking);
        $url = tenantUrl($this->tenant, 'confirmar/'.$booking->manage_token);

        // A prévia do link (GET) não confirma.
        $this->get($url)->assertOk()->assertSee('Confirmo minha presença');
        expect($booking->fresh()->confirmed_by_client_at)->toBeNull();

        $this->from($url)->post($url)->assertRedirect($url);

        $fresh = $booking->fresh();
        expect($fresh->confirmed_by_client_at)->not->toBeNull()
            ->and($fresh->history->last()->note)->toBe('Presença confirmada pelo cliente')
            ->and(MessageLog::query()->where('event', 'booking.client_confirmed.professional')->count())->toBe(1);

        $this->get($url)->assertSee('Presença confirmada');

        // Repetir não duplica nada.
        $this->from($url)->post($url);
        expect(MessageLog::query()->where('event', 'booking.client_confirmed.professional')->count())->toBe(1);
    });

    it('recusa confirmar agendamento que não está confirmado', function () {
        $booking = bookFor('2026-12-02 09:00');
        $url = tenantUrl($this->tenant, 'confirmar/'.$booking->manage_token);

        $this->get($url)->assertOk()->assertDontSee('Confirmo minha presença');
        $this->from($url)->post($url)->assertSessionHasErrors();
    });
});

describe('relatório mensal', function () {
    it('resume o mês anterior no fuso da profissional', function () {
        $this->travelTo(local('2026-11-10 10:00'));
        $service = app(BookingService::class);

        foreach (['2026-11-11 10:00', '2026-11-12 10:00'] as $when) {
            $b = bookFor($when);
            $service->approve($b);
            $this->travelTo(local($when)->addHours(2));
            $service->complete($b);
            $this->travelTo(local('2026-11-10 10:00'));
        }

        $noShow = bookFor('2026-11-13 10:00');
        $service->approve($noShow);
        $this->travelTo(local('2026-11-13 12:00'));
        $service->noShow($noShow);

        $this->travelTo(local('2026-12-01 09:00'));
        MessageLog::query()->delete();

        $stats = app(Engagement::class)->monthlyStats($this->tenant);

        expect($stats['mes'])->toBe('Novembro de 2026')
            ->and($stats['atendimentos'])->toBe(2)
            ->and($stats['faturamento'])->toBe('R$ 300,00')
            ->and($stats['faltas'])->toBe(1)
            ->and($stats['top_cliente'])->toBe('Carla (2)');

        $this->artisan('messaging:monthly-report')->assertSuccessful();

        $report = MessageLog::query()->where('event', 'platform.monthly_report')->sole();
        expect($report->instance)->toBe('agencia')
            ->and($report->recipient)->toBe('5511988887777')
            ->and($report->body)->toContain('Resumo de Novembro de 2026')
            ->and($report->body)->toContain('Faturamento: R$ 300,00');
    });
});

describe('painel', function () {
    beforeEach(fn () => $this->actingAs($this->owner));

    it('conecta pelo QR code e mostra o número', function () {
        evolutionRoutes(['GET /instance/connectionState/*' => Http::response(['instance' => ['state' => 'close']])]);

        $this->get(tenantUrl($this->tenant, 'painel/whatsapp'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Painel/WhatsApp/Index')
                ->where('instance.exists', false)
                ->where('available', true));

        $this->postJson(tenantUrl($this->tenant, 'painel/whatsapp/qr'))
            ->assertOk()
            ->assertJson(['qr' => 'data:image/png;base64,QR', 'pairingCode' => 'ABCD1234']);

        $instance = WhatsAppInstance::query()->sole();
        expect($instance->instance_name)->toBe('mbp-t'.$this->tenant->id)
            ->and($instance->token)->toBe('token-da-instancia')
            ->and($instance->state)->toBe('connecting');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/instance/create')
            && $r->header('apikey')[0] === 'chave-global-de-teste'
            && $r['instanceName'] === 'mbp-t'.$this->tenant->id);

        // Leu o QR: o estado vira "open" e o número aparece.
        evolutionRoutes();

        $this->getJson(tenantUrl($this->tenant, 'painel/whatsapp/estado'))
            ->assertOk()
            ->assertJsonPath('instance.state', 'open')
            ->assertJsonPath('instance.phone', '(11) 97777-6666');
    });

    it('envia mensagem de teste pelo WhatsApp conectado', function () {
        connectWhatsApp();

        $this->post(tenantUrl($this->tenant, 'painel/whatsapp/teste'), ['phone' => '(11) 95555-4444'])
            ->assertSessionHasNoErrors();

        expect(sentWhatsApp()[0]['number'])->toBe('5511955554444');
    });

    it('salva os avisos e os textos e restaura o padrão', function () {
        $this->put(tenantUrl($this->tenant, 'painel/whatsapp/avisos'), [
            'notify_customer' => true,
            'notify_professional' => false,
            'reminder_hours' => 12,
            'monthly_report' => false,
        ])->assertSessionHasNoErrors();

        expect(MessagingSettings::for($this->tenant->refresh())->reminderHours())->toBe(12);

        $this->put(tenantUrl($this->tenant, 'painel/whatsapp/avisos'), [...MessagingSettings::DEFAULTS, 'reminder_hours' => 5])
            ->assertSessionHasErrors('reminder_hours');

        $this->put(tenantUrl($this->tenant, 'painel/whatsapp/mensagens/booking.confirmed.customer'), ['body' => 'Confirmado, {cliente}!'])
            ->assertSessionHasNoErrors();
        expect(MessageTemplate::query()->sole()->body)->toBe('Confirmado, {cliente}!');

        // Mensagem da agência não é editável.
        $this->put(tenantUrl($this->tenant, 'painel/whatsapp/mensagens/platform.suspended'), ['body' => 'x'])->assertNotFound();

        $this->delete(tenantUrl($this->tenant, 'painel/whatsapp/mensagens/booking.confirmed.customer'));
        expect(MessageTemplate::query()->count())->toBe(0);
    });

    it('mostra só os envios da própria profissional', function () {
        bookFor();
        MessageLog::query()->create([
            'tenant_id' => null, 'channel' => 'mail', 'event' => 'platform.payment_received.admin', 'audience' => 'admin',
            'recipient' => 'admin@agencia.com', 'body' => 'segredo da agência', 'status' => 'sent',
        ]);

        $this->get(tenantUrl($this->tenant, 'painel/whatsapp'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('logs', 2)
                ->where('logs.0.event', 'Novo agendamento (para você)'));
    });
});

it('normaliza telefone para o WhatsApp', function () {
    expect(Phone::whatsapp('(11) 99999-0000'))->toBe('5511999990000')
        ->and(Phone::whatsapp('011 3333-4444'))->toBe('551133334444')
        ->and(Phone::whatsapp('+55 21 98888-7777'))->toBe('5521988887777')
        ->and(Phone::whatsapp('1234'))->toBeNull()
        ->and(Phone::whatsapp(null))->toBeNull();
});

it('não cria nada na Evolution quando a profissional é ativada sem a API configurada', function () {
    config(['services.evolution.url' => null]);
    app()->forgetInstance(EvolutionClient::class);

    TenantFactory::provisioned(slug: 'bia');

    Http::assertNothingSent();
});

it('não manda lembrete de agendamento que já começou', function () {
    $booking = bookFor('2026-12-01 13:00');
    app(BookingService::class)->approve($booking);
    $this->travelTo(local('2026-12-01 14:00'));

    app(Engagement::class)->sendReminders($this->tenant);

    expect($booking->fresh()->reminder_sent_at)->toBeNull()
        ->and(Booking::query()->where('status', BookingStatus::Confirmed)->count())->toBe(1);
});
