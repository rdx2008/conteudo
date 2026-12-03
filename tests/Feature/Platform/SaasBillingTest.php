<?php

use App\Domains\Platform\Billing\BillingCycle;
use App\Domains\Platform\Billing\PlatformBilling;
use App\Enums\CouponType;
use App\Enums\InvoiceStatus;
use App\Enums\Module;
use App\Enums\TenantStatus;
use App\Models\Coupon;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkingHour;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Critério de pronto da Fase 3: a profissional se cadastra, paga, recebe o
| painel, é suspensa ao atrasar e volta ao pagar.
| Hoje (São Paulo): terça, 01/12/2026. Carência 5 dias, fatura 5 dias antes.
*/

const PLATFORM_TOKEN = 'token-do-webhook-da-agencia-com-mais-de-32-caracteres';

beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));

    config([
        // Montada em partes para o gitleaks não tratar a chave falsa como segredo.
        'services.asaas_platform.key' => '$aact_'.'hmlg_'.str_repeat('1', 30).'agencia',
        'services.asaas_platform.environment' => 'sandbox',
        'services.asaas_platform.webhook_token' => PLATFORM_TOKEN,
    ]);

    $this->plan = Plan::factory()->withModules([Module::Scheduling, Module::Bio])->create([
        'name' => 'Essencial',
        'monthly_price_cents' => 4990,
        'is_active' => true,
    ]);

    Http::fake(function (HttpRequest $request) {
        $path = preg_replace('#^https://api(-sandbox)?\.asaas\.com/v3#', '', strtok($request->url(), '?'));

        return match (true) {
            $request->method() === 'POST' && $path === '/customers' => Http::response(['id' => 'cus_agencia_1']),
            $request->method() === 'POST' && $path === '/payments' => Http::response([
                'id' => 'pay_mensal_'.strtolower($request['billingType']),
                'status' => 'PENDING',
                'invoiceUrl' => 'https://sandbox.asaas.com/i/mensal',
            ]),
            str_ends_with($path, '/pixQrCode') => Http::response(['encodedImage' => base64_encode('png'), 'payload' => 'pix-da-mensalidade']),
            $request->method() === 'DELETE' => Http::response(['deleted' => true]),
            default => Http::response(['errors' => [['description' => "não simulado: {$path}"]]], 404),
        };
    });
});

function signup(array $overrides = []): TestResponse
{
    return test()->post(hostUrl('platform', 'seja-profissional'), [
        'plan_id' => test()->plan->id,
        'business_name' => 'Ana Terapias',
        'owner_name' => 'Ana Souza',
        'email' => 'ana@exemplo.com',
        'password' => 'senha-forte-123',
        'password_confirmation' => 'senha-forte-123',
        'whatsapp' => '(11) 99999-0000',
        'document' => '529.982.247-25',
        'slug' => 'ana-terapias',
        'terms' => '1',
        ...$overrides,
    ]);
}

function platformWebhook(string $chargeId, string $event = 'PAYMENT_RECEIVED', string $token = PLATFORM_TOKEN): TestResponse
{
    return test()->postJson(
        hostUrl('platform', 'webhooks/asaas/platform'),
        ['id' => 'evt_'.uniqid(), 'event' => $event, 'payment' => ['id' => $chargeId, 'status' => 'RECEIVED']],
        ['asaas-access-token' => $token],
    );
}

function activeTenant(string $nextCharge): Tenant
{
    $tenant = TenantFactory::provisioned(plan: test()->plan, slug: 'bia');
    $tenant->forceFill(['next_charge_date' => $nextCharge, 'document' => '52998224725', 'activated_at' => now()])->save();

    return $tenant->refresh();
}

describe('cadastro', function () {
    it('cria a conta pendente com a 1ª fatura vencendo hoje', function () {
        $response = signup();

        $tenant = Tenant::query()->where('slug', 'ana-terapias')->sole();
        $invoice = PlatformInvoice::query()->sole();

        $response->assertRedirect($invoice->payUrl());

        expect($tenant->status)->toBe(TenantStatus::Pending)
            ->and($tenant->document)->toBe('52998224725')
            ->and($tenant->owner->email)->toBe('ana@exemplo.com')
            ->and($tenant->isMember($tenant->owner))->toBeTrue()
            ->and($invoice->due_date->toDateString())->toBe('2026-12-01')
            ->and($invoice->total_cents)->toBe(4990)
            ->and($tenant->activeModules())->toBe([]);
    });

    it('aplica cupom percentual só na 1ª fatura', function () {
        Coupon::query()->create(['code' => 'bemvinda', 'type' => CouponType::Percent, 'value' => 50, 'max_uses' => 10]);

        signup(['coupon' => 'BEMVINDA']);

        $invoice = PlatformInvoice::query()->sole();

        expect($invoice->discount_cents)->toBe(2495)
            ->and($invoice->total_cents)->toBe(2495)
            ->and($invoice->items)->toHaveCount(2)
            ->and(Coupon::query()->sole()->used_count)->toBe(1);
    });

    it('ativa direto com cupom trial e adia a 1ª cobrança', function () {
        Coupon::query()->create(['code' => 'TESTE14', 'type' => CouponType::Trial, 'value' => 14]);

        signup(['coupon' => 'teste14'])->assertRedirect();

        $tenant = Tenant::query()->sole();

        expect($tenant->status)->toBe(TenantStatus::Active)
            ->and($tenant->next_charge_date->toDateString())->toBe('2026-12-15')
            ->and(PlatformInvoice::query()->count())->toBe(0)
            // Agenda padrão criada na 1ª ativação: seg a sex.
            ->and(app(CurrentTenant::class)->run($tenant, fn () => WorkingHour::query()->count()))->toBe(5);
    });

    it('recusa cupom esgotado', function () {
        Coupon::query()->create(['code' => 'UNICO', 'type' => CouponType::Percent, 'value' => 10, 'max_uses' => 1, 'used_count' => 1]);

        signup(['coupon' => 'UNICO'])->assertSessionHasErrors(['coupon' => 'Este cupom esgotou.']);

        expect(Tenant::query()->count())->toBe(0);
    });

    it('valida endereço, documento e e-mail', function () {
        TenantFactory::provisioned(slug: 'ocupado');
        User::factory()->create(['email' => 'usado@exemplo.com']);

        // Um e-mail por tentativa: o limite é de 3 cadastros por e-mail ao dia.
        signup(['slug' => 'ocupado', 'email' => 'a@exemplo.com'])->assertSessionHasErrors('slug');
        signup(['slug' => 'admin', 'email' => 'b@exemplo.com'])->assertSessionHasErrors('slug');
        signup(['slug' => 'Com Espaço', 'email' => 'c@exemplo.com'])->assertSessionHasErrors('slug');
        signup(['document' => '111.111.111-11', 'email' => 'd@exemplo.com'])->assertSessionHasErrors('document');
    });

    it('recusa e-mail que já tem conta', function () {
        User::factory()->create(['email' => 'usado@exemplo.com']);

        signup(['email' => 'usado@exemplo.com'])->assertSessionHasErrors('email');
    });

    it('limita tentativas de cadastro', function () {
        foreach (range(1, 3) as $i) {
            signup(['document' => 'x', 'email' => 'mesmo@exemplo.com']);
        }

        signup(['email' => 'mesmo@exemplo.com'])->assertStatus(429);
    });

    it('aceita CNPJ válido', function () {
        signup(['document' => '11.222.333/0001-81'])->assertSessionHasNoErrors();
    });

    it('mostra os erros em português, nunca a chave da tradução', function () {
        $this->from(hostUrl('platform', 'seja-profissional'))
            ->post(hostUrl('platform', 'seja-profissional'), ['email' => 'x'])
            ->assertSessionHasErrors([
                'email' => 'O e-mail precisa ser um e-mail válido.',
                'owner_name' => 'Preencha seu nome.',
                'terms' => 'É preciso aceitar os termos de uso.',
            ]);

        $this->followingRedirects()
            ->post(hostUrl('platform', 'seja-profissional'), ['email' => 'x'])
            ->assertSee('Confira os campos abaixo.')
            ->assertSee('Preencha seu nome.')
            ->assertDontSee('validation.');
    });

    it('a tela de cadastro usa o visual da home', function () {
        $this->get(hostUrl('platform', 'seja-profissional'))
            ->assertOk()
            ->assertSee('plataforma/telas.css', false)
            ->assertSee('Crie a sua conta')
            ->assertSee('name="plan_id"', false);
    });
});

describe('pagamento e ativação', function () {
    it('cadastra, paga o Pix e libera o painel', function () {
        signup();
        $invoice = PlatformInvoice::query()->sole();

        $this->post(hostUrl('platform', 'pagamento/'.$invoice->token), ['method' => 'pix'])
            ->assertRedirect($invoice->payUrl());

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/customers') && $r['cpfCnpj'] === '52998224725');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payments')
            && $r['value'] == 49.9
            && $r['externalReference'] === 'platform_invoice:'.$invoice->id);

        $this->get($invoice->payUrl())->assertSee('pix-da-mensalidade');

        platformWebhook('pay_mensal_pix')->assertOk();

        $tenant = Tenant::query()->sole();

        expect($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
            ->and($tenant->status)->toBe(TenantStatus::Active)
            ->and($tenant->next_charge_date->toDateString())->toBe('2027-01-01')
            ->and($tenant->activeModules())->toContain(Module::Scheduling);

        $this->get($invoice->payUrl())->assertSee('Pagamento confirmado');

        // Entra no painel com o acesso criado no cadastro.
        $this->post(tenantUrl($tenant, 'entrar'), ['email' => 'ana@exemplo.com', 'password' => 'senha-forte-123'])
            ->assertRedirect(tenantUrl($tenant, 'painel'));
        $this->get(tenantUrl($tenant, 'painel/agenda'))->assertOk();
    });

    it('recusa aviso da agência com token errado', function () {
        signup();

        platformWebhook('pay_mensal_pix', token: 'falso')->assertUnauthorized();

        expect(Tenant::query()->sole()->status)->toBe(TenantStatus::Pending);
    });

    it('manda o cartão para a página do Asaas da agência', function () {
        signup();
        $invoice = PlatformInvoice::query()->sole();

        $this->post(hostUrl('platform', 'pagamento/'.$invoice->token), ['method' => 'credit_card'])
            ->assertRedirect('https://sandbox.asaas.com/i/mensal');
    });
});

describe('rotina diária', function () {
    it('gera a fatura 5 dias antes do vencimento, uma vez só', function () {
        $tenant = activeTenant('2026-12-06');

        app(BillingCycle::class)->run(CarbonImmutable::parse('2026-12-01'));
        app(BillingCycle::class)->run(CarbonImmutable::parse('2026-12-01'));

        $invoice = PlatformInvoice::query()->sole();

        expect($invoice->tenant_id)->toBe($tenant->id)
            ->and($invoice->due_date->toDateString())->toBe('2026-12-06')
            ->and($invoice->period_end->toDateString())->toBe('2027-01-05');
    });

    it('não gera fatura antes da hora', function () {
        activeTenant('2026-12-10');

        app(BillingCycle::class)->run(CarbonImmutable::parse('2026-12-01'));

        expect(PlatformInvoice::query()->count())->toBe(0);
    });

    it('atrasa, suspende e volta ao pagar', function () {
        $tenant = activeTenant('2026-12-06');
        $cycle = app(BillingCycle::class);

        $cycle->run(CarbonImmutable::parse('2026-12-01'));
        $invoice = PlatformInvoice::query()->sole();

        // Venceu: inadimplente, módulos continuam (carência).
        $cycle->run(CarbonImmutable::parse('2026-12-07'));
        $tenant->refresh();
        expect($invoice->fresh()->status)->toBe(InvoiceStatus::Overdue)
            ->and($tenant->status)->toBe(TenantStatus::Overdue)
            ->and($tenant->hasModule(Module::Scheduling))->toBeTrue();

        // Ainda dentro da carência de 5 dias.
        $cycle->run(CarbonImmutable::parse('2026-12-11'));
        expect($tenant->fresh()->status)->toBe(TenantStatus::Overdue);

        // Passou da carência: suspensa, site fora do ar.
        $cycle->run(CarbonImmutable::parse('2026-12-12'));
        $tenant->refresh();
        expect($tenant->status)->toBe(TenantStatus::Suspended)
            ->and($tenant->activeModules())->toBe([]);
        $this->get(tenantUrl($tenant, '/'))->assertStatus(503);

        // Pagou: volta e o ciclo avança a partir do vencimento pago.
        $this->post(hostUrl('platform', 'pagamento/'.$invoice->token), ['method' => 'pix']);
        platformWebhook('pay_mensal_pix')->assertOk();

        $tenant->refresh();
        expect($tenant->status)->toBe(TenantStatus::Active)
            ->and($tenant->next_charge_date->toDateString())->toBe('2027-01-06');
        $this->get(tenantUrl($tenant, '/'))->assertOk();
    });

    it('cancela no fim do período quando pedido', function () {
        $tenant = activeTenant('2026-12-06');
        $tenant->forceFill(['cancel_at_period_end' => true])->save();

        app(BillingCycle::class)->run(CarbonImmutable::parse('2026-12-01'));
        expect(PlatformInvoice::query()->count())->toBe(0)
            ->and($tenant->fresh()->status)->toBe(TenantStatus::Active);

        app(BillingCycle::class)->run(CarbonImmutable::parse('2026-12-06'));
        expect($tenant->fresh()->status)->toBe(TenantStatus::Canceled);
    });

    it('cancela cadastro que nunca pagou depois de 30 dias', function () {
        signup();

        app(BillingCycle::class)->run(CarbonImmutable::parse('2027-01-02'));

        expect(Tenant::query()->sole()->status)->toBe(TenantStatus::Canceled)
            ->and(PlatformInvoice::query()->sole()->status)->toBe(InvoiceStatus::Canceled);
    });
});

describe('área de assinatura no painel', function () {
    it('mostra a fatura a pagar mesmo com a conta suspensa', function () {
        $tenant = activeTenant('2026-12-06');
        $invoice = app(PlatformBilling::class)->invoiceFor($tenant, CarbonImmutable::parse('2026-12-06'));
        $invoice->forceFill(['status' => InvoiceStatus::Overdue])->save();
        $tenant->forceFill(['status' => TenantStatus::Suspended])->save();

        $this->actingAs($tenant->owner)
            ->get(tenantUrl($tenant, 'painel/assinatura'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Painel/Subscription/Index')
                ->where('subscription.status', 'suspended')
                ->where('due.payUrl', $invoice->payUrl()));
    });

    it('agenda e desfaz o cancelamento', function () {
        $tenant = activeTenant('2026-12-20');

        $this->actingAs($tenant->owner)->post(tenantUrl($tenant, 'painel/assinatura/cancelar'))->assertSessionHas('success');
        expect($tenant->fresh()->cancel_at_period_end)->toBeTrue();

        $this->actingAs($tenant->owner)->post(tenantUrl($tenant, 'painel/assinatura/retomar'));
        expect($tenant->fresh()->cancel_at_period_end)->toBeFalse();
    });

    it('baixa manual pelo admin reativa a profissional', function () {
        $tenant = activeTenant('2026-12-06');
        $invoice = app(PlatformBilling::class)->invoiceFor($tenant, CarbonImmutable::parse('2026-12-06'));
        $invoice->forceFill(['status' => InvoiceStatus::Overdue])->save();
        $tenant->forceFill(['status' => TenantStatus::Suspended])->save();

        app(PlatformBilling::class)->markPaid($invoice, reason: 'Baixa manual');

        expect($tenant->fresh()->status)->toBe(TenantStatus::Active);
    });
});
