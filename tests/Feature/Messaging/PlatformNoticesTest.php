<?php

use App\Domains\Messaging\Evolution\EvolutionClient;
use App\Domains\Platform\Billing\BillingCycle;
use App\Domains\Platform\Billing\PlatformBilling;
use App\Enums\InvoiceStatus;
use App\Enums\MessageChannel;
use App\Enums\TenantStatus;
use App\Mail\NoticeMail;
use App\Models\MessageLog;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/*
| Avisos da agência (escopo P13): mensalidade gerada, vence em 3 dias,
| vence amanhã, em atraso, suspensa, reativada e, para o admin, paga.
| Hoje (São Paulo): terça, 01/12/2026.
*/

beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));

    config([
        'services.evolution.url' => 'https://evo.test',
        'services.evolution.key' => 'chave-global-de-teste',
        'services.evolution.platform_instance' => 'agencia',
        'platform.admin_whatsapp' => '11911112222',
    ]);
    app()->forgetInstance(EvolutionClient::class);

    Mail::fake();
    Http::fake(fn (HttpRequest $r) => match (true) {
        str_contains($r->url(), '/message/sendText/') => Http::response(['key' => ['id' => 'm']], 201),
        str_contains($r->url(), '/instance/connectionState/') => Http::response(['instance' => ['state' => 'open']]),
        default => Http::response([], 404),
    });

    $this->plan = Plan::factory()->create(['monthly_price_cents' => 4990]);
    $this->tenant = TenantFactory::provisioned(plan: $this->plan, slug: 'bia');
    $this->tenant->forceFill(['whatsapp' => '11988887777', 'activated_at' => now()])->save();
});

function noticeEvents(): array
{
    return MessageLog::query()->where('audience', 'professional')->orderBy('id')->pluck('event')->all();
}

it('avisa a mensalidade gerada com o link de pagamento', function () {
    $invoice = app(PlatformBilling::class)->invoiceFor($this->tenant, CarbonImmutable::parse('2026-12-06'));

    $log = MessageLog::query()->where('event', 'platform.invoice_created')->sole();

    expect($log->instance)->toBe('agencia')
        ->and($log->recipient)->toBe('5511988887777')
        ->and($log->body)->toContain('R$ 49,90')
        ->and($log->body)->toContain('06/12/2026')
        ->and($log->body)->toContain($invoice->payUrl());

    // Idempotente: pedir a mesma fatura não avisa de novo.
    app(PlatformBilling::class)->invoiceFor($this->tenant, CarbonImmutable::parse('2026-12-06'));
    expect(MessageLog::query()->where('event', 'platform.invoice_created')->count())->toBe(1);
});

it('lembra 3 dias e 1 dia antes, uma vez cada', function () {
    $this->tenant->forceFill(['next_charge_date' => '2026-12-04'])->save();
    app(PlatformBilling::class)->invoiceFor($this->tenant, CarbonImmutable::parse('2026-12-04'));

    app(BillingCycle::class)->run(CarbonImmutable::parse('2026-12-01'));
    app(BillingCycle::class)->run(CarbonImmutable::parse('2026-12-01'));
    app(BillingCycle::class)->run(CarbonImmutable::parse('2026-12-03'));

    expect(noticeEvents())->toBe(['platform.invoice_created', 'platform.invoice_due_3', 'platform.invoice_due_1']);
});

it('avisa o atraso, a suspensão e a reativação', function () {
    $invoice = app(PlatformBilling::class)->invoiceFor($this->tenant, CarbonImmutable::parse('2026-11-28'));

    app(BillingCycle::class)->run(CarbonImmutable::parse('2026-11-29'));
    expect($this->tenant->refresh()->status)->toBe(TenantStatus::Overdue);

    app(BillingCycle::class)->run(CarbonImmutable::parse('2026-12-04'));
    expect($this->tenant->refresh()->status)->toBe(TenantStatus::Suspended);

    app(PlatformBilling::class)->markPaid($invoice->refresh(), reason: 'Teste');
    expect($this->tenant->refresh()->status)->toBe(TenantStatus::Active);

    expect(noticeEvents())->toBe([
        'platform.invoice_created',
        'platform.invoice_overdue',
        'platform.suspended',
        'platform.reactivated',
    ]);

    $overdue = MessageLog::query()->where('event', 'platform.invoice_overdue')->sole();
    expect($overdue->body)->toContain('por 5 dias');
});

it('avisa o admin da mensalidade paga por WhatsApp e e-mail', function () {
    User::factory()->create(['email' => 'dono@agencia.com', 'is_super_admin' => true]);
    $invoice = app(PlatformBilling::class)->invoiceFor($this->tenant, CarbonImmutable::parse('2026-12-06'));

    app(PlatformBilling::class)->markPaid($invoice);
    app(PlatformBilling::class)->markPaid($invoice->refresh());

    $admin = MessageLog::query()->where('audience', 'admin')->get();

    expect($admin)->toHaveCount(2)
        ->and($admin->firstWhere('channel', MessageChannel::WhatsApp)->recipient)->toBe('5511911112222')
        ->and($admin->firstWhere('channel', MessageChannel::Mail)->recipient)->toBe('dono@agencia.com');

    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo('dono@agencia.com') && str_contains($m->subjectLine, 'Bia'));
    expect($invoice->refresh()->status)->toBe(InvoiceStatus::Paid);
});

it('sem WhatsApp da agência, avisa a profissional por e-mail', function () {
    config(['services.evolution.platform_instance' => null]);

    app(PlatformBilling::class)->invoiceFor($this->tenant, CarbonImmutable::parse('2026-12-06'));

    $log = MessageLog::query()->where('event', 'platform.invoice_created')->sole();
    expect($log->channel)->toBe(MessageChannel::Mail)
        ->and($log->recipient)->toBe(Tenant::query()->find($this->tenant->id)?->owner?->email);

    Http::assertNothingSent();
});

it('não avisa fatura zerada por cupom', function () {
    $plan = Plan::factory()->create(['monthly_price_cents' => 0]);
    $tenant = TenantFactory::provisioned(plan: $plan, slug: 'cris');

    app(PlatformBilling::class)->invoiceFor($tenant, CarbonImmutable::parse('2026-12-06'));

    expect(MessageLog::query()->where('tenant_id', $tenant->id)->count())->toBe(0)
        ->and(PlatformInvoice::query()->where('tenant_id', $tenant->id)->sole()->status)->toBe(InvoiceStatus::Paid);
});

it('abre o log de mensagens e o WhatsApp da agência no admin', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);
    app(PlatformBilling::class)->invoiceFor($this->tenant, CarbonImmutable::parse('2026-12-06'));

    $this->actingAs($admin)
        ->get(hostUrl('admin', 'message-logs'))
        ->assertOk()
        ->assertSee('Mensalidade gerada');

    $this->actingAs($admin)
        ->get(hostUrl('admin', 'platform-whats-app'))
        ->assertOk()
        ->assertSee('agencia')
        ->assertSee('Conectado');
});
