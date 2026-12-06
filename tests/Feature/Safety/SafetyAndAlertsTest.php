<?php

use App\Domains\Directory\AvailabilityAlerts;
use App\Domains\Directory\DirectoryListings;
use App\Domains\Safety\SafetySettings;
use App\Domains\Scheduling\BookingService;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\Module;
use App\Jobs\NotifyListingAvailable;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\DirectoryAlert;
use App\Models\MessageLog;
use App\Models\Plan;
use App\Models\SafetyCheck;
use App\Models\Service;
use App\Models\TenantPaymentSettings;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Database\Factories\TenantFactory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

/*
| Contato de confiança, "me avise quando estiver disponível", cobrança
| discreta e páginas públicas em inglês.
*/

beforeEach(function () {
    Queue::fake();
    config(['services.evolution.platform_instance' => 'agencia']);
});

/** Mensagens registradas para um evento (sem o escopo de tenant). */
function logsFor(string $event): Collection
{
    return MessageLog::query()->withoutGlobalScopes()->where('event', $event)->get();
}

describe('contato de confiança', function () {
    beforeEach(function () {
        $this->travelTo(local('2026-12-01 10:00'));
        $this->owner = User::factory()->create();
        $this->tenant = agendaTenant(slug: 'ana');
        $this->tenant->forceFill(['whatsapp' => '11988887777'])->save();
        $this->tenant->members()->attach($this->owner->id, ['role' => 'owner']);
        $this->service = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 15000]);
        $this->customer = Customer::factory()->create(['name' => 'Carlos Souza', 'phone' => '(11) 99999-0000']);
        $this->booking = app(BookingService::class)->create($this->customer, $this->service, local('2026-12-03 10:00'), BookingSource::Panel);
        $this->booking->forceFill(['status' => BookingStatus::Confirmed])->save();
        $this->travelTo(local('2026-12-03 09:00'));
    });

    function safetyOn(array $extra = []): void
    {
        SafetySettings::save(test()->tenant, [
            'enabled' => true, 'contact_name' => 'Júlia', 'contact_phone' => '(11) 97777-6666',
            'grace_minutes' => 30, 'share_client_phone' => true, 'place' => 'Rua das Flores, 10', ...$extra,
        ]);
    }

    it('fica desligado por padrão e não acompanha nada', function () {
        $this->travelTo(local('2026-12-03 10:01'));
        $this->artisan('safety:tick')->assertSuccessful();

        expect(SafetyCheck::query()->count())->toBe(0);
    });

    it('avisa o contato quando começa e manda o link para ela', function () {
        safetyOn();
        $this->travelTo(local('2026-12-03 10:01'));
        $this->artisan('safety:tick')->assertSuccessful();

        $check = SafetyCheck::query()->sole();
        expect($check->due_at->equalTo(local('2026-12-03 11:30')))->toBeTrue();

        $contact = logsFor('safety.started.contact')->sole();
        expect($contact->recipient)->toBe('5511977776666')
            ->and($contact->body)->toContain('Carlos · (11) 99999-0000')
            ->and($contact->body)->toContain('10:00 às 11:00')
            ->and($contact->body)->toContain('11:30')
            ->and($contact->body)->toContain('Rua das Flores, 10')
            ->and($contact->body)->not->toContain('Souza');

        $pro = logsFor('safety.link.professional')->sole();
        expect($pro->recipient)->toBe('5511988887777')
            ->and($pro->body)->toContain('/seguranca/'.$check->token);

        // Rodar de novo não duplica.
        $this->artisan('safety:tick');
        expect(SafetyCheck::query()->count())->toBe(1)
            ->and(logsFor('safety.started.contact'))->toHaveCount(1);
    });

    it('só manda o primeiro nome quando ela não quer compartilhar o telefone', function () {
        safetyOn(['share_client_phone' => false]);
        $this->travelTo(local('2026-12-03 10:01'));
        $this->artisan('safety:tick');

        expect(logsFor('safety.started.contact')->sole()->body)->toContain('Cliente: Carlos')->not->toContain('99999');
    });

    it('lembra no fim e alerta o contato quando ela não confirma', function () {
        safetyOn();
        $this->travelTo(local('2026-12-03 10:01'));
        $this->artisan('safety:tick');

        $this->travelTo(local('2026-12-03 11:01'));
        $this->artisan('safety:tick');
        expect(logsFor('safety.reminder.professional'))->toHaveCount(1)
            ->and(logsFor('safety.alert.contact'))->toHaveCount(0);

        $this->travelTo(local('2026-12-03 11:31'));
        $this->artisan('safety:tick');
        expect(logsFor('safety.alert.contact')->sole()->body)->toContain('ALERTA')
            ->and(SafetyCheck::query()->sole()->alerted_at)->not->toBeNull();

        // Uma vez só.
        $this->travelTo(local('2026-12-03 11:40'));
        $this->artisan('safety:tick');
        expect(logsFor('safety.alert.contact'))->toHaveCount(1);
    });

    it('"terminei" pelo link encerra sem alerta e avisa o contato', function () {
        safetyOn();
        $this->travelTo(local('2026-12-03 10:01'));
        $this->artisan('safety:tick');
        $check = SafetyCheck::query()->sole();

        $this->get(tenantUrl($this->tenant, 'seguranca/'.$check->token))->assertOk()
            ->assertSee('Terminei, está tudo bem')->assertSee('Júlia')->assertSee('Carlos');

        $this->post(tenantUrl($this->tenant, 'seguranca/'.$check->token.'/ok'))->assertRedirect();

        expect($check->refresh()->ok_at)->not->toBeNull()
            ->and(logsFor('safety.ok.contact'))->toHaveCount(1);

        $this->travelTo(local('2026-12-03 12:00'));
        $this->artisan('safety:tick');
        expect(logsFor('safety.alert.contact'))->toHaveCount(0);
    });

    it('"preciso de ajuda" alerta o contato na hora', function () {
        safetyOn();
        $this->travelTo(local('2026-12-03 10:20'));
        $this->artisan('safety:tick');
        $check = SafetyCheck::query()->sole();

        $this->post(tenantUrl($this->tenant, 'seguranca/'.$check->token.'/ajuda'))->assertRedirect();

        expect($check->refresh()->help_at)->not->toBeNull()
            ->and(logsFor('safety.help.contact')->sole()->body)->toContain('URGENTE');

        $this->get(tenantUrl($this->tenant, 'seguranca/'.$check->token))->assertSee('Ligar 190');
    });

    it('marcar o atendimento como concluído vale como "está tudo bem"', function () {
        safetyOn();
        $this->travelTo(local('2026-12-03 10:01'));
        $this->artisan('safety:tick');

        $this->travelTo(local('2026-12-03 11:05'));
        app(BookingService::class)->complete(Booking::query()->sole(), $this->owner->id);

        expect(SafetyCheck::query()->sole()->ok_at)->not->toBeNull();
    });

    it('não comparecimento encerra o acompanhamento sem alerta falso', function () {
        safetyOn();
        $this->travelTo(local('2026-12-03 10:01'));
        $this->artisan('safety:tick');

        $this->travelTo(local('2026-12-03 10:20'));
        app(BookingService::class)->noShow(Booking::query()->sole(), $this->owner->id);

        $this->travelTo(local('2026-12-03 11:31'));
        $this->artisan('safety:tick');

        expect(SafetyCheck::query()->sole()->ok_at)->not->toBeNull()
            ->and(logsFor('safety.alert.contact'))->toHaveCount(0);
    });

    it('depois do pedido de ajuda não manda lembrete nem segundo alerta', function () {
        safetyOn();
        $this->travelTo(local('2026-12-03 10:20'));
        $this->artisan('safety:tick');
        $check = SafetyCheck::query()->sole();
        $this->post(tenantUrl($this->tenant, 'seguranca/'.$check->token.'/ajuda'));

        $this->travelTo(local('2026-12-03 11:01'));
        $this->artisan('safety:tick');
        $this->travelTo(local('2026-12-03 11:31'));
        $this->artisan('safety:tick');

        expect(logsFor('safety.help.contact'))->toHaveCount(1)
            ->and(logsFor('safety.reminder.professional'))->toHaveCount(0)
            ->and(logsFor('safety.alert.contact'))->toHaveCount(0);
    });

    it('remarcar libera um lembrete novo para o horário novo', function () {
        $this->booking->forceFill(['reminder_sent_at' => now()])->save();

        app(BookingService::class)->reschedule($this->booking, local('2026-12-04 15:00'), $this->owner->id, false);

        expect($this->booking->refresh()->reminder_sent_at)->toBeNull();
    });

    it('link inválido ou vencido dá 404', function () {
        safetyOn();
        $this->travelTo(local('2026-12-03 10:01'));
        $this->artisan('safety:tick');
        $check = SafetyCheck::query()->sole();

        $this->get(tenantUrl($this->tenant, 'seguranca/'.str_repeat('x', 48)))->assertNotFound();
        $this->travelTo(local('2026-12-04 10:00'));
        $this->get(tenantUrl($this->tenant, 'seguranca/'.$check->token))->assertNotFound();
    });

    it('a profissional configura no painel e o WhatsApp do contato é obrigatório', function () {
        $this->actingAs($this->owner);

        $this->get(tenantUrl($this->tenant, 'painel/seguranca'))->assertOk();

        $this->put(tenantUrl($this->tenant, 'painel/seguranca'), [
            'enabled' => true, 'contact_name' => 'Júlia', 'contact_phone' => '123', 'grace_minutes' => 30, 'share_client_phone' => true,
        ])->assertSessionHasErrors('contact_phone');

        $this->put(tenantUrl($this->tenant, 'painel/seguranca'), [
            'enabled' => true, 'contact_name' => 'Júlia', 'contact_phone' => '11977776666', 'grace_minutes' => 45, 'share_client_phone' => false,
        ])->assertSessionHasNoErrors();

        $s = SafetySettings::for($this->tenant->refresh());
        expect($s->active())->toBeTrue()->and($s->graceMinutes())->toBe(45)->and($s->shareClientPhone())->toBeFalse();
    });
});

describe('me avise quando estiver disponível', function () {
    beforeEach(function () {
        Storage::fake('public');
        $plan = Plan::factory()->withModules([Module::Scheduling, Module::Directory])->create();
        $tenant = TenantFactory::provisioned(plan: $plan, slug: 'bia');
        app(CurrentTenant::class)->set($tenant);
        $service = app(DirectoryListings::class);
        $this->listing = $service->forTenant($tenant);
        $service->save($this->listing, ['title' => 'Bia Massagens', 'city' => 'Sorocaba', 'state' => 'SP', 'neighborhood' => 'Centro']);
        $service->approve($this->listing);
        app(CurrentTenant::class)->set(null);
        $this->listing->refresh();
    });

    it('pede confirmação pelo WhatsApp antes de valer', function () {
        $this->post(hostUrl('directory', 'anuncio/'.$this->listing->slug.'/avisar'), ['phone' => '(15) 99876-5432'])
            ->assertRedirect()->assertSessionHas('alert_status', 'sent');

        $alert = DirectoryAlert::query()->sole();
        expect($alert->phone)->toBe('5515998765432')->and($alert->confirmed_at)->toBeNull();
        expect(logsFor('directory.alert.confirm')->sole()->body)->toContain('/avisos/confirmar/'.$alert->token);

        // A prévia de link (GET) não confirma.
        $this->get(hostUrl('directory', 'avisos/confirmar/'.$alert->token))->assertOk()->assertSee('Quero receber o aviso');
        expect($alert->refresh()->confirmed_at)->toBeNull();

        $this->post(hostUrl('directory', 'avisos/confirmar/'.$alert->token))->assertOk()->assertSee('aviso ligado');
        expect($alert->refresh()->confirmed_at)->not->toBeNull();
    });

    it('não reenvia a confirmação seguida para o mesmo número', function () {
        $alerts = app(AvailabilityAlerts::class);
        expect($alerts->subscribe($this->listing, '15998765432'))->toBe('sent')
            ->and($alerts->subscribe($this->listing, '15998765432'))->toBe('sent')
            ->and($alerts->subscribe($this->listing, '123'))->toBe('invalid');

        expect(logsFor('directory.alert.confirm'))->toHaveCount(1);
    });

    it('limita as mensagens de confirmação por número, somando os anúncios', function () {
        $key = 'directory-alert-confirm:5515998765432';
        foreach (range(1, AvailabilityAlerts::MAX_CONFIRMATIONS_PER_DAY) as $_) {
            RateLimiter::hit($key, 86400);
        }

        expect(app(AvailabilityAlerts::class)->subscribe($this->listing, '15998765432'))->toBe('sent');
        expect(logsFor('directory.alert.confirm'))->toHaveCount(0);
        RateLimiter::clear($key);
    });

    it('avisa só quem confirmou quando ela liga "Disponível agora", no máximo a cada 12 h', function () {
        DirectoryAlert::query()->create(['directory_listing_id' => $this->listing->id, 'phone' => '5515998765432', 'token' => str_repeat('a', 40), 'confirmed_at' => now()]);
        DirectoryAlert::query()->create(['directory_listing_id' => $this->listing->id, 'phone' => '5515911112222', 'token' => str_repeat('b', 40)]);

        $listings = app(DirectoryListings::class);
        $listings->setAvailable($this->listing, true);
        Queue::assertPushed(NotifyListingAvailable::class);

        $alerts = app(AvailabilityAlerts::class);
        expect($alerts->notify($this->listing->refresh()))->toBe(1);
        expect(logsFor('directory.alert.available')->sole()->recipient)->toBe('5515998765432');

        expect($alerts->notify($this->listing))->toBe(0);
        $this->travel(13)->hours();
        $listings->setAvailable($this->listing, true);
        expect($alerts->notify($this->listing->refresh()))->toBe(1);
    });

    it('para os avisos pelo link (pede o toque no botão)', function () {
        $alert = DirectoryAlert::query()->create(['directory_listing_id' => $this->listing->id, 'phone' => '5515998765432', 'token' => str_repeat('c', 40), 'confirmed_at' => now()]);

        $this->get(hostUrl('directory', 'avisos/parar/'.$alert->token))->assertOk()->assertSee('Parar os avisos deste anúncio');
        expect(DirectoryAlert::query()->count())->toBe(1);

        $this->post(hostUrl('directory', 'avisos/parar/'.$alert->token), ['all' => 1])->assertOk()->assertSee('Avisos desligados');
        expect(DirectoryAlert::query()->count())->toBe(0);
    });

    it('mostra o formulário no anúncio', function () {
        $this->get(hostUrl('directory', 'anuncio/'.$this->listing->slug))->assertOk()
            ->assertSee('Me avise quando estiver disponível')
            ->assertSee('A profissional não vê o seu número');
    });

    it('anúncios em inglês com ?lang=en, guardando a escolha', function () {
        $res = $this->get(hostUrl('directory', 'anuncio/'.$this->listing->slug.'?lang=en'))->assertOk()
            ->assertSee('Notify me when available')
            ->assertSee('Book a session')
            ->assertSee('<html lang="en">', false)
            ->assertHeader('Content-Language', 'en')
            ->assertCookie('lang', 'en');

        $this->withCookie('lang', 'en')->get(hostUrl('directory', 'perto-de-mim'))->assertOk()->assertSee('Near me');
        $this->withCookie('lang', 'pt')->get(hostUrl('directory', 'anuncio/'.$this->listing->slug))->assertSee('Agendar horário');
    });

    it('fica em português sem escolha, mesmo com o navegador em inglês', function () {
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get(hostUrl('directory', '/'))
            ->assertSee('Buscar por cidade')
            ->assertSee('hreflang="en"', false);
    });
});

describe('cobrança discreta', function () {
    it('descreve a cobrança sem o nome do serviço por padrão', function () {
        $settings = new TenantPaymentSettings;
        expect($settings->chargeDescription('AB12CD34', 'Massagem tântrica em 03/12'))->toBe('Serviços de bem-estar · Pedido AB12CD34');

        $settings->forceFill(['discreet_billing' => true, 'billing_label' => 'Estúdio Ana']);
        $settings->exists = true;
        expect($settings->chargeDescription('AB12CD34', 'x'))->toBe('Estúdio Ana · Pedido AB12CD34');

        $settings->discreet_billing = false;
        expect($settings->chargeDescription('AB12CD34', 'Massagem relaxante'))->toBe('Massagem relaxante');
    });

    it('a profissional ajusta o texto no painel', function () {
        $owner = User::factory()->create();
        $tenant = agendaTenant(slug: 'ana');
        $tenant->members()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner);

        $this->put(tenantUrl($tenant, 'painel/pagamentos/discricao'), ['discreet_billing' => true, 'billing_label' => '<script>'])
            ->assertSessionHasErrors('billing_label');
        $this->put(tenantUrl($tenant, 'painel/pagamentos/discricao'), ['discreet_billing' => true, 'billing_label' => 'Bem-estar & Cia'])
            ->assertSessionHasNoErrors();

        expect(TenantPaymentSettings::query()->sole()->chargeDescription('X1', 'y'))->toBe('Bem-estar & Cia · Pedido X1');
    });
});
