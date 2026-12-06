<?php

use App\Domains\Growth\Onboarding;
use App\Domains\Messaging\Campaigns;
use App\Domains\Messaging\MessagingSettings;
use App\Domains\Messaging\Templates;
use App\Domains\Platform\Billing\PlatformBilling;
use App\Domains\Platform\Metrics;
use App\Domains\Platform\Referrals;
use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\Waitlist;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\InvoiceStatus;
use App\Enums\MessageStatus;
use App\Enums\PaymentStatus;
use App\Enums\TenantStatus;
use App\Filament\Widgets\BusinessStats;
use App\Filament\Widgets\RevenueChart;
use App\Models\Booking;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Models\WhatsAppInstance;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Fase 11 (retenção): primeiros passos, campanhas e reativação por
| WhatsApp, lista de espera, programa de indicação e números da agência.
| Hoje (São Paulo): terça, 01/12/2026.
*/

beforeEach(function () {
    // A anonimização apaga pastas do tenant: nunca no disco de verdade.
    Storage::fake('public');
    Storage::fake('local');
    $this->travelTo(local('2026-12-01 10:00'));
    Queue::fake();

    $this->owner = User::factory()->create(['email' => 'ana@exemplo.com']);
    $this->tenant = agendaTenant(slug: 'ana');
    $this->tenant->forceFill(['owner_user_id' => $this->owner->id])->save();
    $this->tenant->members()->attach($this->owner->id, ['role' => 'owner']);
    $this->service = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 15000, 'is_active' => true]);
});

/** Cliente com consentimento de WhatsApp e um atendimento concluído há $days dias. */
function retentionCustomer(string $name, int $daysAgo = 60, array $attrs = [], bool $completed = true): Customer
{
    $customer = Customer::factory()->create(array_merge([
        'name' => $name,
        'phone' => '(15) 99999-'.str_pad((string) random_int(1000, 9999), 4, '0'),
        'email' => strtolower(str_replace(' ', '.', $name)).'@exemplo.com',
    ], $attrs));

    if (! array_key_exists('whatsapp_consent_at', $attrs)) {
        $customer->forceFill(['whatsapp_consent_at' => now()->subDays(100)])->save();
    }

    if ($completed) {
        retentionBooking($customer, now()->subDays($daysAgo), BookingStatus::Completed);
    }

    return $customer;
}

function retentionBooking(Customer $customer, CarbonImmutable|Carbon\Carbon $start, BookingStatus $status): Booking
{
    return Booking::query()->create([
        'customer_id' => $customer->id,
        'service_id' => test()->service->id,
        'starts_at' => $start,
        'ends_at' => $start->copy()->addHour(),
        'status' => $status,
        'payment_status' => PaymentStatus::Unpaid,
        'price_cents' => 15000,
        'source' => BookingSource::Site,
    ]);
}

function connectInstance(): WhatsAppInstance
{
    return WhatsAppInstance::query()->create(['instance_name' => 'mbp-t'.test()->tenant->id, 'state' => 'open']);
}

describe('primeiros passos', function () {
    it('lista o que falta, com pontuação, e some com o que já foi feito', function () {
        $tenant = $this->tenant->refresh();
        $onboarding = app(Onboarding::class)->for($tenant);
        $done = collect($onboarding['steps'])->keyBy('key');

        expect($done['services']['done'])->toBeTrue()
            ->and($done['hours']['done'])->toBeTrue()
            ->and($done['whatsapp']['done'])->toBeFalse()
            ->and($onboarding['score'])->toBeGreaterThan(0)->toBeLessThan(100)
            ->and($onboarding['next'])->toHaveCount(3);

        connectInstance();
        $after = app(Onboarding::class)->for($tenant->refresh());
        expect(collect($after['steps'])->firstWhere('key', 'whatsapp')['done'])->toBeTrue()
            ->and($after['score'])->toBeGreaterThan($onboarding['score']);
    });

    it('aparece na visão geral do painel', function () {
        $this->actingAs($this->owner)->get(tenantUrl($this->tenant, 'painel'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Painel/Dashboard')
                ->has('onboarding.steps')
                ->has('onboarding.next', 3)
                ->where('onboarding.next.0.key', 'whatsapp'));
    });
});

describe('campanhas e reativação', function () {
    it('escolhe só quem pode receber', function () {
        retentionCustomer('Bia Ok', 60);
        retentionCustomer('Recente', 10);
        retentionCustomer('Sem aceite', 60, ['whatsapp_consent_at' => null]);
        retentionCustomer('Saiu', 60, ['whatsapp_opt_out_at' => now()->subDay()]);
        retentionCustomer('Bloqueada', 60, ['is_blocked' => true]);
        retentionCustomer('Anonimizada', 60, ['anonymized_at' => now()->subDay()]);
        retentionCustomer('Sem telefone', 60, ['phone' => '123']);
        $marcada = retentionCustomer('Com horário', 60);
        retentionBooking($marcada, now()->addDays(3), BookingStatus::Confirmed);
        retentionCustomer('Nunca veio', 60, [], completed: false);

        $campaigns = app(Campaigns::class);

        expect($campaigns->recipients('inactive_30')->pluck('name')->all())->toBe(['Bia Ok'])
            ->and($campaigns->recipients('inactive_90')->count())->toBe(0)
            // "Todas" inclui também quem veio há pouco.
            ->and($campaigns->recipients('all')->pluck('name')->sort()->values()->all())->toBe(['Bia Ok', 'Com horário', 'Recente']);
    });

    it('envia a campanha só por WhatsApp, com link para sair, e registra o resultado', function () {
        connectInstance();
        retentionCustomer('Bia Souza', 60);
        retentionCustomer('Carla Lima', 80);

        $campaign = app(Campaigns::class)->send('inactive_30', 'Oi, {cliente}! Tenho horários livres. Reserve: {link}', $this->owner->id);

        expect($campaign->total)->toBe(2);
        $logs = MessageLog::query()->where('campaign_id', $campaign->id)->orderBy('id')->get();
        expect($logs)->toHaveCount(2)
            ->and($logs[0]->event)->toBe('customer.campaign')
            ->and($logs[0]->channel->value)->toBe('whatsapp')
            ->and($logs[0]->body)->toContain('Oi, Bia!')
            ->and($logs[0]->body)->toContain('Para não receber mais avisos')
            ->and($logs[0]->body)->toContain('/conta/mensagens/')
            ->and($logs[0]->body)->not->toContain('/conta/acesso')
            ->and($logs[0]->fallback_email)->toBeNull();

        expect(app(Campaigns::class)->results($campaign))->toBe(['queued' => 2, 'sent' => 0, 'failed' => 0]);
    });

    it('recusa campanha sem WhatsApp, com texto curto, repetida no dia ou sem destinatária', function () {
        retentionCustomer('Bia', 60);
        $campaigns = app(Campaigns::class);

        expect(fn () => $campaigns->send('inactive_30', 'Olá, tudo bem com você hoje?'))->toThrow(ValidationException::class);

        connectInstance();
        expect(fn () => $campaigns->send('inactive_30', 'oi'))->toThrow(ValidationException::class)
            ->and(fn () => $campaigns->send('inactive_90', 'Olá, tudo bem com você hoje?'))->toThrow(ValidationException::class);

        $campaigns->send('inactive_30', 'Olá, tudo bem com você hoje?');
        expect(fn () => $campaigns->send('all', 'Outra campanha no mesmo dia.'))->toThrow(ValidationException::class);
    });

    it('não manda de novo para quem acabou de receber', function () {
        connectInstance();
        retentionCustomer('Bia', 60);
        app(Campaigns::class)->send('inactive_30', 'Olá, tudo bem com você hoje?');

        $this->travelTo(local('2026-12-05 10:00'));
        expect(app(Campaigns::class)->recipients('inactive_30'))->toHaveCount(0);

        $this->travelTo(local('2026-12-25 10:00'));
        expect(app(Campaigns::class)->recipients('inactive_30'))->toHaveCount(1);
    });

    it('a reativação automática respeita a opção, o teto diário e o intervalo', function () {
        connectInstance();
        foreach (range(1, 25) as $i) {
            retentionCustomer('Cliente '.$i, 70);
        }
        $campaigns = app(Campaigns::class);
        $tenant = $this->tenant->refresh();

        expect($campaigns->reactivate($tenant))->toBe(0);

        MessagingSettings::save($tenant, ['reactivation' => true, 'reactivation_days' => 60]);
        expect($campaigns->reactivate($tenant->refresh()))->toBe(Campaigns::REACTIVATION_PER_DAY);
        // Mesmo dia: o teto já foi usado.
        expect($campaigns->reactivate($tenant))->toBe(0);

        $log = MessageLog::query()->where('event', 'customer.reactivation')->first();
        expect($log->body)->toContain('Faz um tempinho')->and($log->body)->toContain('Para não receber mais avisos');

        // Dia seguinte: as 5 que sobraram (as 20 de ontem esperam o intervalo).
        $this->travelTo(local('2026-12-02 10:00'));
        expect($campaigns->reactivate($tenant))->toBe(5);
    });

    it('salvar os avisos do WhatsApp não apaga a opção de reativação', function () {
        $tenant = $this->tenant->refresh();
        MessagingSettings::save($tenant, ['reactivation' => true, 'reactivation_days' => 90]);

        MessagingSettings::save($tenant->refresh(), ['reminder_hours' => 6]);

        $settings = MessagingSettings::for($tenant->refresh());
        expect($settings->reactivation())->toBeTrue()
            ->and($settings->reactivationDays())->toBe(90)
            ->and($settings->reminderHours())->toBe(6);
    });

    it('o comando diário roda por profissional e a tela do painel mostra grupos e histórico', function () {
        connectInstance();
        retentionCustomer('Bia', 60);
        MessagingSettings::save($this->tenant->refresh(), ['reactivation' => true, 'reactivation_days' => 30]);

        $this->artisan('messaging:reactivation')->assertSuccessful();
        expect(MessageLog::query()->where('event', 'customer.reactivation')->count())->toBe(1);

        $this->actingAs($this->owner)->get(tenantUrl($this->tenant, 'painel/campanhas'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Painel/Campaigns/Index')
                ->where('whatsappConnected', true)
                ->where('reactivation.enabled', true)
                ->has('segments', 4));
    });

    it('a tela abre com as opções padrão (reativação em 45 dias)', function () {
        retentionCustomer('Bia', 50);

        $this->actingAs($this->owner)->get(tenantUrl($this->tenant, 'painel/campanhas'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('reactivation.days', 45)
                ->where('reactivation.enabled', false)
                ->where('reactivation.eligible', 1));
    });

    it('envia pelo painel e liga a reativação', function () {
        connectInstance();
        retentionCustomer('Bia', 60);

        $this->actingAs($this->owner)
            ->post(tenantUrl($this->tenant, 'painel/campanhas'), ['segment' => 'inactive_30', 'body' => 'Olá, {cliente}! Que tal voltar? {link}'])
            ->assertSessionHas('success');
        expect(Campaign::query()->withoutGlobalScope(TenantScope::class)->sole()->total)->toBe(1);

        $this->actingAs($this->owner)
            ->post(tenantUrl($this->tenant, 'painel/campanhas'), ['segment' => 'inactive_30', 'body' => 'Outra no mesmo dia, ok?'])
            ->assertSessionHasErrors('body');

        $this->actingAs($this->owner)
            ->put(tenantUrl($this->tenant, 'painel/campanhas/reativacao'), ['enabled' => true, 'days' => 60])
            ->assertSessionHas('success');
        expect(MessagingSettings::for($this->tenant->refresh())->reactivation())->toBeTrue();

        $this->actingAs($this->owner)
            ->put(tenantUrl($this->tenant, 'painel/campanhas/reativacao'), ['enabled' => true, 'days' => 7])
            ->assertSessionHasErrors('days');
    });
});

describe('lista de espera', function () {
    it('a cliente entra pelo site e pedir de novo só renova', function () {
        $url = tenantUrl($this->tenant, 'agendar/lista-de-espera');
        $payload = ['service_id' => $this->service->id, 'date' => '2026-12-03', 'name' => 'Carla Souza', 'email' => 'carla@exemplo.com', 'phone' => '15999990000'];

        $this->post($url, $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post($url, $payload)->assertSessionHasNoErrors();

        $entry = WaitlistEntry::query()->withoutGlobalScope(TenantScope::class)->sole();
        expect($entry->status)->toBe(WaitlistEntry::WAITING)
            ->and($entry->day->toDateString())->toBe('2026-12-03');

        $customer = Customer::query()->withoutGlobalScope(TenantScope::class)->where('email', 'carla@exemplo.com')->sole();
        expect($customer->whatsapp_consent_at)->not->toBeNull();

        // Data passada e robô não entram.
        $this->post($url, [...$payload, 'date' => '2026-11-20'])->assertSessionHasErrors('date');
        $this->post($url, [...$payload, 'website' => 'spam'])->assertStatus(422);
    });

    it('o formulário da lista de espera aparece quando o dia está sem horário', function () {
        // Domingo não tem expediente.
        $this->get(tenantUrl($this->tenant, 'agendar?servico='.$this->service->id.'&data=2026-12-06'))
            ->assertOk()
            ->assertSee('Avise-me se abrir um horário');
    });

    it('quando um horário abre, avisa as primeiras da fila, uma vez', function () {
        $bookings = app(BookingService::class);
        $first = retentionCustomer('Primeira', 5, completed: false);
        $booking = $bookings->create($first, $this->service, local('2026-12-03 10:00'), BookingSource::Panel);

        $waiting = collect(['Ana W', 'Bea W', 'Cris W', 'Dani W'])->map(function (string $name): Customer {
            $c = retentionCustomer($name, 5, completed: false);
            app(Waitlist::class)->join($c, test()->service, '2026-12-03');

            return $c;
        });

        $bookings->cancel($booking, null, byCustomer: true, reason: 'Imprevisto');

        $logs = MessageLog::query()->where('event', 'customer.waitlist')->orderBy('id')->get();
        expect($logs)->toHaveCount(Waitlist::NOTIFY_LIMIT)
            ->and($logs[0]->body)->toContain('Abriu um horário')->and($logs[0]->body)->toContain('Relaxante')->and($logs[0]->body)->toContain('servico='.$this->service->id)
            ->and(WaitlistEntry::query()->where('status', WaitlistEntry::NOTIFIED)->count())->toBe(3)
            ->and(WaitlistEntry::query()->where('status', WaitlistEntry::WAITING)->count())->toBe(1);

        // Mesmas já avisadas não recebem de novo; a quarta é a próxima.
        $second = $bookings->create(retentionCustomer('Outra', 5, completed: false), $this->service, local('2026-12-03 11:00'), BookingSource::Panel);
        $bookings->cancel($second, null, byCustomer: true);
        expect(MessageLog::query()->where('event', 'customer.waitlist')->count())->toBe(4)
            ->and($waiting)->toHaveCount(4);
    });

    it('não avisa de dia passado, de outro serviço ou sem horário livre', function () {
        $other = Service::factory()->create(['name' => 'Pedras', 'duration_minutes' => 60, 'is_active' => true]);
        $customer = retentionCustomer('Ana W', 5, completed: false);
        app(Waitlist::class)->join($customer, $this->service, '2026-12-03');

        $waitlist = app(Waitlist::class);
        expect($waitlist->slotFreed($other, local('2026-12-03 10:00')))->toBe(0)
            // Domingo: sem expediente, nada livre.
            ->and($waitlist->slotFreed($this->service, local('2026-12-06 10:00')))->toBe(0)
            ->and($waitlist->slotFreed($this->service, local('2026-11-20 10:00')))->toBe(0)
            ->and(WaitlistEntry::query()->where('status', WaitlistEntry::NOTIFIED)->count())->toBe(0);

        expect($waitlist->slotFreed($this->service, local('2026-12-03 10:00')))->toBe(1);
    });

    it('a profissional vê e remove a fila no painel', function () {
        $customer = retentionCustomer('Ana W', 5, completed: false);
        $entry = app(Waitlist::class)->join($customer, $this->service, '2026-12-03');

        $this->actingAs($this->owner)->get(tenantUrl($this->tenant, 'painel/lista-de-espera'))
            ->assertInertia(fn (Assert $page) => $page->component('Painel/Waitlist/Index')->has('entries', 1)->where('entries.0.customer', 'Ana W'));

        $this->actingAs($this->owner)->delete(tenantUrl($this->tenant, 'painel/lista-de-espera/'.$entry->id))->assertSessionHas('success');
        expect(WaitlistEntry::query()->count())->toBe(0);
    });
});

describe('indicação', function () {
    beforeEach(function () {
        Http::fake();
        $this->plan = Plan::factory()->create(['name' => 'Essencial', 'monthly_price_cents' => 4990, 'is_active' => true]);
        $this->referrer = TenantFactory::provisioned(plan: $this->plan, slug: 'indica');
        $this->referred = TenantFactory::provisioned(plan: $this->plan, slug: 'nova', status: TenantStatus::Pending);
        $this->referred->forceFill(['referred_by_tenant_id' => $this->referrer->id])->save();
        app(CurrentTenant::class)->set(null);
    });

    it('cada profissional tem um código único e um link de cadastro', function () {
        $referrals = app(Referrals::class);
        $code = $referrals->codeFor($this->referrer);

        expect($code)->toHaveLength(8)->and($referrals->codeFor($this->referrer->refresh()))->toBe($code)
            ->and($referrals->resolve(strtolower($code))?->id)->toBe($this->referrer->id)
            ->and($referrals->resolve('INVALIDO'))->toBeNull()
            ->and($referrals->link($this->referrer))->toContain('seja-profissional?ref='.$code);
    });

    it('o cadastro mostra a indicação e guarda quem indicou, menos a si mesma', function () {
        $code = app(Referrals::class)->codeFor($this->referrer);

        $this->get(hostUrl('platform', 'seja-profissional?ref='.$code))
            ->assertOk()
            ->assertSee('indicação de')
            ->assertSee($this->referrer->name)
            ->assertSee('R$ 25,00')
            ->assertSee('name="ref" value="'.$code.'"', false);

        $payload = fn (string $slug, string $email) => [
            'plan_id' => $this->plan->id, 'business_name' => 'Nova Marca', 'owner_name' => 'Nova Dona', 'email' => $email,
            'password' => 'senha-forte-123', 'password_confirmation' => 'senha-forte-123', 'whatsapp' => '(11) 99999-0000',
            'document' => '529.982.247-25', 'slug' => $slug, 'terms' => '1', 'ref' => $code,
        ];

        $this->post(hostUrl('platform', 'seja-profissional'), $payload('nova-marca', 'nova@exemplo.com'))->assertSessionHasNoErrors();
        expect(Tenant::query()->where('slug', 'nova-marca')->value('referred_by_tenant_id'))->toBe($this->referrer->id);

        // Mesmo e-mail do dono do código: não vale indicar a si mesma.
        $this->referrer->forceFill(['owner_user_id' => User::factory()->create(['email' => 'indica@exemplo.com'])->id])->save();
        $this->post(hostUrl('platform', 'seja-profissional'), [...$payload('outra-marca', 'indica@exemplo.com'), 'email' => 'indica2@exemplo.com'])->assertSessionHasNoErrors();
        $this->referrer->owner->forceFill(['email' => 'mesmo@exemplo.com'])->save();
        $this->post(hostUrl('platform', 'seja-profissional'), [...$payload('terceira', 'mesmo@exemplo.com')])->assertSessionHasErrors('email');
    });

    it('a 1ª mensalidade da indicada ganha desconto, a 2ª não', function () {
        $billing = app(PlatformBilling::class);

        $first = $billing->invoiceFor($this->referred, CarbonImmutable::parse('2026-12-01'));
        expect($first->total_cents)->toBe(4990 - 2500)
            ->and($first->discount_cents)->toBe(2500)
            ->and($first->items()->pluck('description')->implode('|'))->toContain('Indicação');

        $second = $billing->invoiceFor($this->referred, CarbonImmutable::parse('2027-01-01'));
        expect($second->total_cents)->toBe(4990);
    });

    it('quando a indicada paga, quem indicou ganha crédito, uma vez, e usa na próxima fatura', function () {
        $billing = app(PlatformBilling::class);
        $invoice = $billing->invoiceFor($this->referred, CarbonImmutable::parse('2026-12-01'));

        $billing->markPaid($invoice);
        $billing->markPaid($invoice);

        expect($this->referrer->refresh()->platform_credit_cents)->toBe(2500)
            ->and($this->referred->refresh()->referral_rewarded_at)->not->toBeNull();

        $mine = $billing->invoiceFor($this->referrer, CarbonImmutable::parse('2026-12-10'));
        expect($mine->total_cents)->toBe(4990 - 2500)
            ->and($mine->credit_used_cents)->toBe(2500)
            ->and($this->referrer->refresh()->platform_credit_cents)->toBe(0)
            ->and($mine->items()->pluck('description')->implode('|'))->toContain('Crédito de indicação');
    });

    it('o crédito nunca passa do valor da fatura', function () {
        $this->referrer->forceFill(['platform_credit_cents' => 9000])->save();

        $invoice = app(PlatformBilling::class)->invoiceFor($this->referrer, CarbonImmutable::parse('2026-12-10'));

        expect($invoice->total_cents)->toBe(0)
            ->and($invoice->credit_used_cents)->toBe(4990)
            ->and($invoice->refresh()->status)->toBe(InvoiceStatus::Paid)
            ->and($this->referrer->refresh()->platform_credit_cents)->toBe(9000 - 4990);
    });

    it('cancelar a fatura devolve o crédito usado', function () {
        $this->referrer->forceFill(['platform_credit_cents' => 1000])->save();
        $billing = app(PlatformBilling::class);
        $invoice = $billing->invoiceFor($this->referrer, CarbonImmutable::parse('2026-12-10'));

        expect($invoice->credit_used_cents)->toBe(1000)
            ->and($this->referrer->refresh()->platform_credit_cents)->toBe(0);

        $invoice->forceFill(['status' => InvoiceStatus::Canceled])->save();
        app(Referrals::class)->restoreCredit($invoice);

        expect($this->referrer->refresh()->platform_credit_cents)->toBe(1000)
            ->and($invoice->refresh()->credit_used_cents)->toBe(0);
    });

    it('limita as indicações premiadas por profissional', function () {
        config(['platform.referral.max_rewards' => 1]);
        $billing = app(PlatformBilling::class);
        $other = TenantFactory::provisioned(plan: $this->plan, slug: 'segunda', status: TenantStatus::Pending);
        $other->forceFill(['referred_by_tenant_id' => $this->referrer->id])->save();

        $billing->markPaid($billing->invoiceFor($this->referred, CarbonImmutable::parse('2026-12-01')));
        $billing->markPaid($billing->invoiceFor($other, CarbonImmutable::parse('2026-12-01')));

        expect($this->referrer->refresh()->platform_credit_cents)->toBe(2500);
    });

    it('a tela de assinatura mostra o link e o saldo', function () {
        $this->referrer->forceFill(['platform_credit_cents' => 2500])->save();
        $owner = $this->referrer->refresh()->owner;

        $this->actingAs($owner)->get(tenantUrl($this->referrer, 'painel/assinatura'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Painel/Subscription/Index')
                ->where('referral.creditCents', 2500)
                ->where('referral.referred', 1)
                ->where('referral.paid', 0)
                ->where('referral.discountCents', 2500));
    });
});

describe('números da agência', function () {
    it('calcula receita recorrente, cancelamentos e conversão', function () {
        $plan = Plan::factory()->create(['monthly_price_cents' => 5000, 'is_active' => true]);
        $active = TenantFactory::provisioned(plan: $plan, slug: 'ativa1');
        TenantFactory::provisioned(plan: $plan, slug: 'ativa2');
        $gone = TenantFactory::provisioned(plan: $plan, slug: 'saiu', status: TenantStatus::Canceled);
        $gone->forceFill(['canceled_at' => now()->subDays(5)])->save();
        TenantFactory::provisioned(plan: $plan, slug: 'pendente', status: TenantStatus::Pending);
        app(CurrentTenant::class)->set(null);
        $m = app(Metrics::class);

        // A "ana" do teste usa o plano padrão da fábrica; conta só as novas.
        expect($m->mrrCents())->toBeGreaterThanOrEqual(10000)
            ->and($m->canceled(30))->toBe(1)
            ->and($m->churnPercent(30))->toBeGreaterThan(0)
            ->and($m->conversion(90)['signups'])->toBeGreaterThanOrEqual(5)
            ->and($m->conversion(90)['converted'])->toBeGreaterThanOrEqual(3)
            ->and($m->monthlyRevenue(6)['labels'])->toHaveCount(6);

        expect($active->refresh()->status)->toBe(TenantStatus::Active);
    });

    it('o painel da agência mostra os novos números', function () {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($admin);
        Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));

        Livewire\Livewire::test(BusinessStats::class)
            ->assertSee('Receita recorrente')
            ->assertSee('Cadastro virou pagante')
            ->assertSee('Crédito de indicação');

        Livewire\Livewire::test(RevenueChart::class)->assertSee('Recebido por mês');

        $this->get(hostUrl('admin', ''))->assertOk();
    });
});

it('as novas mensagens existem no catálogo e a lista de espera é editável', function () {
    $catalog = Templates::CATALOG;

    expect($catalog)->toHaveKeys(['customer.reactivation', 'customer.campaign', 'customer.waitlist'])
        ->and($catalog['customer.reactivation']['editable'])->toBeTrue()
        ->and($catalog['customer.campaign']['editable'])->toBeFalse()
        ->and(MessageStatus::Queued->value)->toBe('queued');
});
