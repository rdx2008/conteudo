<?php

use App\Domains\Domains\CustomDomains;
use App\Domains\Domains\TraefikRoutes;
use App\Domains\Platform\AddOns;
use App\Domains\Platform\Billing\BillingCycle;
use App\Domains\Platform\Billing\PlatformBilling;
use App\Domains\Platform\Metrics;
use App\Enums\DomainStatus;
use App\Enums\DomainType;
use App\Enums\InvoiceStatus;
use App\Enums\TenantStatus;
use App\Filament\Resources\Tenants\Pages\ListTenants;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\TenantAddon;
use App\Models\TenantDomain;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantResolver;
use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

/*
| Domínio próprio como produto: o admin define o preço no plano, a
| profissional contrata (valor proporcional até o vencimento), o valor
| entra na mensalidade e, sem o add-on, o domínio deixa de abrir.
| Hoje (São Paulo): quinta, 10/12/2026.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00', config('platform.default_timezone')));
    Http::fake();
    Queue::fake();
    config(['platform.custom_domains.traefik_dir' => null]);

    $this->plan = Plan::factory()->create(['name' => 'Essencial', 'monthly_price_cents' => 4990, 'custom_domain_cents' => 1990, 'is_active' => true]);
    $this->tenant = TenantFactory::provisioned(plan: $this->plan, slug: 'ana');
    $this->tenant->forceFill(['next_charge_date' => '2026-12-25'])->save();
    app(CurrentTenant::class)->set(null);
});

/** Domínio próprio já verificado, do jeito que a rotina de DNS deixa. */
function verifiedDomain(Tenant $tenant, string $host = 'www.anaterapias.com.br', bool $primary = false): TenantDomain
{
    return TenantDomain::query()->create([
        'tenant_id' => $tenant->id, 'host' => $host, 'type' => DomainType::Custom, 'status' => DomainStatus::Active,
        'is_primary' => $primary, 'verification_token' => str_repeat('a', 32), 'verified_at' => now(),
    ]);
}

describe('contratação', function () {
    it('cobra o período até o próximo vencimento, proporcional aos dias', function () {
        $invoice = app(AddOns::class)->purchaseDomain($this->tenant);

        expect($invoice->kind)->toBe(PlatformInvoice::ADDON)
            ->and($invoice->kindLabel())->toBe('Domínio próprio')
            ->and($invoice->status)->toBe(InvoiceStatus::Open)
            // 15 dias de 30: metade de R$ 19,90.
            ->and($invoice->total_cents)->toBe(995)
            ->and($invoice->items()->first()->description)->toContain('proporcional')
            ->and(TenantAddon::query()->sole()->status)->toBe(TenantAddon::PENDING);

        // Pedir de novo reaproveita a fatura em aberto.
        expect(app(AddOns::class)->purchaseDomain($this->tenant)->id)->toBe($invoice->id)
            ->and(TenantAddon::query()->count())->toBe(1);
    });

    it('sem data de cobrança paga o mês inteiro', function () {
        $this->tenant->forceFill(['next_charge_date' => null])->save();

        expect(app(AddOns::class)->purchaseDomain($this->tenant->refresh())->total_cents)->toBe(1990);
    });

    it('recusa quando o plano não oferece ou já inclui', function () {
        $this->plan->forceFill(['custom_domain_cents' => null])->save();
        expect(fn () => app(AddOns::class)->purchaseDomain($this->tenant))->toThrow(ValidationException::class);

        $this->plan->forceFill(['custom_domain_cents' => 0])->save();
        expect(fn () => app(AddOns::class)->purchaseDomain($this->tenant))->toThrow(ValidationException::class);
    });

    it('pagar liga o domínio sem mexer na assinatura, e pagar de novo não duplica', function () {
        $addons = app(AddOns::class);
        $invoice = $addons->purchaseDomain($this->tenant);
        expect($addons->domainAllowed($this->tenant))->toBeFalse();

        app(PlatformBilling::class)->markPaid($invoice);
        app(PlatformBilling::class)->markPaid($invoice);
        $addons->forgetCache();

        $addon = TenantAddon::query()->sole();
        expect($addon->status)->toBe(TenantAddon::ACTIVE)
            ->and($addon->price_cents)->toBe(1990)
            ->and($addons->domainAllowed($this->tenant))->toBeTrue()
            ->and($this->tenant->refresh()->next_charge_date?->toDateString())->toBe('2026-12-25')
            ->and($this->tenant->status)->toBe(TenantStatus::Active);
    });
});

describe('o que o domínio vale', function () {
    it('sem o add-on o domínio próprio não abre; com ele, abre; ao acabar, fecha', function () {
        verifiedDomain($this->tenant);
        $resolver = app(TenantResolver::class);
        $addons = app(AddOns::class);

        expect($resolver->resolve('www.anaterapias.com.br'))->toBeNull();

        app(PlatformBilling::class)->markPaid($addons->purchaseDomain($this->tenant));
        expect($resolver->resolve('www.anaterapias.com.br')?->id)->toBe($this->tenant->id);

        $addons->cancelDomain($this->tenant->refresh());
        // Cancelado, mas pago até o vencimento: continua abrindo.
        expect($resolver->resolve('www.anaterapias.com.br')?->id)->toBe($this->tenant->id);

        $this->travelTo(CarbonImmutable::parse('2026-12-26 06:00', config('platform.default_timezone')));
        expect($addons->expire())->toBe(1)
            ->and($resolver->resolve('www.anaterapias.com.br'))->toBeNull()
            // O endereço da plataforma segue abrindo.
            ->and($resolver->resolve($this->tenant->slug.'.'.config('platform.domain'))?->id)->toBe($this->tenant->id);
    });

    it('plano com domínio incluso não precisa contratar', function () {
        $this->plan->forceFill(['custom_domain_cents' => 0])->save();
        verifiedDomain($this->tenant);

        expect(app(AddOns::class)->domainAllowed($this->tenant))->toBeTrue()
            ->and(app(TenantResolver::class)->resolve('www.anaterapias.com.br')?->id)->toBe($this->tenant->id);
    });

    it('os links voltam ao endereço da plataforma quando o domínio principal não vale', function () {
        verifiedDomain($this->tenant, primary: true);

        expect($this->tenant->url('/'))->toContain($this->tenant->slug.'.'.config('platform.domain'))
            ->and($this->tenant->url('/'))->not->toContain('anaterapias');

        app(AddOns::class)->grantCourtesy($this->tenant);
        expect($this->tenant->refresh()->url('/'))->toContain('www.anaterapias.com.br');
    });

    it('o proxy só recebe os domínios de quem tem direito', function () {
        verifiedDomain($this->tenant);
        $other = TenantFactory::provisioned(plan: $this->plan, slug: 'bia');
        verifiedDomain($other, 'www.bia.com.br');
        app(CurrentTenant::class)->set(null);
        app(AddOns::class)->grantCourtesy($other);

        $yaml = app(TraefikRoutes::class)->yaml();

        expect($yaml)->toContain('www.bia.com.br')->and($yaml)->not->toContain('www.anaterapias.com.br');
    });

    it('cancelar tira o domínio principal que deixou de valer', function () {
        $domain = verifiedDomain($this->tenant, primary: true);
        $addons = app(AddOns::class);
        $addons->grantCourtesy($this->tenant);

        $addons->revokeCourtesy($this->tenant->refresh());

        expect($domain->refresh()->is_primary)->toBeFalse()
            ->and(TenantDomain::query()->where('tenant_id', $this->tenant->id)->where('type', DomainType::Subdomain)->value('is_primary'))->toBeTrue();
    });
});

describe('cobrança', function () {
    it('entra na mensalidade e sai depois do cancelamento', function () {
        $addons = app(AddOns::class);
        app(PlatformBilling::class)->markPaid($addons->purchaseDomain($this->tenant));
        $billing = app(PlatformBilling::class);

        $next = $billing->invoiceFor($this->tenant->refresh(), CarbonImmutable::parse('2026-12-25'));
        expect($next->subtotal_cents)->toBe(4990 + 1990)
            ->and($next->total_cents)->toBe(6980)
            ->and($next->items()->pluck('description')->implode('|'))->toContain('Domínio próprio · mensal')
            ->and($next->items()->pluck('amount_cents')->all())->toBe([4990, 1990]);

        $addons->cancelDomain($this->tenant->refresh());
        $after = $billing->invoiceFor($this->tenant->refresh(), CarbonImmutable::parse('2027-01-25'));
        expect($after->total_cents)->toBe(4990);
    });

    it('a fatura do add-on não entra no ciclo da mensalidade e a receita recorrente soma o domínio', function () {
        $invoice = app(AddOns::class)->purchaseDomain($this->tenant);
        $this->tenant->forceFill(['status' => TenantStatus::Active])->save();

        app(BillingCycle::class)->run(CarbonImmutable::parse('2026-12-30'));
        expect($invoice->refresh()->status)->toBe(InvoiceStatus::Open)
            ->and($this->tenant->refresh()->status)->toBe(TenantStatus::Active);

        $mrrBefore = app(Metrics::class)->mrrCents();
        app(PlatformBilling::class)->markPaid($invoice);
        expect(app(Metrics::class)->mrrCents())->toBe($mrrBefore + 1990)
            ->and(app(Metrics::class)->addonsMrrCents())->toBe(1990);
    });

    it('a página de pagamento mostra o que está sendo cobrado', function () {
        $invoice = app(AddOns::class)->purchaseDomain($this->tenant);

        $this->get($invoice->payUrl())->assertOk()->assertSee('Domínio próprio');
    });
});

describe('painel da profissional', function () {
    it('mostra a oferta, bloqueia o cadastro sem o add-on e leva para o pagamento', function () {
        $owner = $this->tenant->owner;

        $this->actingAs($owner)->get(tenantUrl($this->tenant, 'painel/dominio'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Painel/Domain/Index')
                ->where('addon.offered', true)
                ->where('addon.allowed', false)
                ->where('addon.priceCents', 1990)
                ->where('addon.firstChargeCents', 995));

        $this->actingAs($owner)->post(tenantUrl($this->tenant, 'painel/dominio'), ['host' => 'www.anaterapias.com.br'])
            ->assertSessionHas('error');
        expect(TenantDomain::query()->where('type', DomainType::Custom)->count())->toBe(0);

        $response = $this->actingAs($owner)->post(tenantUrl($this->tenant, 'painel/dominio/contratar'));
        $invoice = PlatformInvoice::query()->where('kind', PlatformInvoice::ADDON)->sole();
        $response->assertRedirect($invoice->payUrl());

        $this->actingAs($owner)->get(tenantUrl($this->tenant, 'painel/dominio'))
            ->assertInertia(fn (Assert $page) => $page->where('addon.pendingPayUrl', $invoice->payUrl()));

        app(PlatformBilling::class)->markPaid($invoice);
        $this->actingAs($owner)->post(tenantUrl($this->tenant, 'painel/dominio'), ['host' => 'www.anaterapias.com.br'])
            ->assertSessionHas('success');
        expect(TenantDomain::query()->where('type', DomainType::Custom)->count())->toBe(1);
    });

    it('cancela o plano do domínio e avisa até quando vale', function () {
        $owner = $this->tenant->owner;
        app(PlatformBilling::class)->markPaid(app(AddOns::class)->purchaseDomain($this->tenant));

        $this->actingAs($owner)->post(tenantUrl($this->tenant, 'painel/dominio/cancelar-plano'))
            ->assertSessionHas('success');

        $this->actingAs($owner)->get(tenantUrl($this->tenant, 'painel/dominio'))
            ->assertInertia(fn (Assert $page) => $page->where('addon.allowed', true)->where('addon.canceling', true)->where('addon.until', '25/12/2026'));

        $this->actingAs($owner)->post(tenantUrl($this->tenant, 'painel/dominio/cancelar-plano'))->assertSessionHasErrors('addon');
    });

    it('mostra o valor do domínio na assinatura', function () {
        app(PlatformBilling::class)->markPaid(app(AddOns::class)->purchaseDomain($this->tenant));

        $this->actingAs($this->tenant->owner)->get(tenantUrl($this->tenant, 'painel/assinatura'))
            ->assertInertia(fn (Assert $page) => $page->where('subscription.addonsCents', 1990));
    });
});

describe('agência', function () {
    it('dá e retira o domínio de cortesia pela lista de profissionais', function () {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($admin);
        Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));

        Livewire::test(ListTenants::class)->callTableAction('domain_courtesy', $this->tenant);
        expect(app(AddOns::class)->hasCourtesy($this->tenant))->toBeTrue();

        Livewire::test(ListTenants::class)->callTableAction('domain_courtesy', $this->tenant->refresh());
        expect(app(AddOns::class)->hasCourtesy($this->tenant))->toBeFalse();
    });

    it('o preço do domínio é definido no plano e aparece na página inicial', function () {
        Plan::factory()->create(['name' => 'Completo', 'custom_domain_cents' => 0, 'is_active' => true, 'sort_order' => 2]);
        $this->plan->forceFill(['sort_order' => 1])->save();

        $this->get(hostUrl('platform'))->assertOk()
            ->assertSee('Domínio próprio incluso')
            ->assertSee('Domínio próprio: + R$ 19,90/mês', false);

        $this->plan->forceFill(['custom_domain_cents' => null])->save();
        $this->get(hostUrl('platform'))->assertDontSee('+ R$ 19,90/mês', false);

        $admin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($admin)->get(hostUrl('admin', 'plans/'.$this->plan->id.'/edit'))->assertOk()->assertSee('Domínio próprio (por mês)');
    });
});

it('o cadastro de domínio da camada de domínios segue igual para quem tem direito', function () {
    app(AddOns::class)->grantCourtesy($this->tenant);

    $domain = app(CustomDomains::class)->add($this->tenant, 'www.anaterapias.com.br', false);

    expect($domain->status)->toBe(DomainStatus::AwaitingDns);
});

describe('disponibilidade do domínio', function () {
    beforeEach(function () {
        // O fake genérico do topo responderia antes dos específicos de cada teste.
        Http::swap(new Factory);
        app(AddOns::class)->grantCourtesy($this->tenant);
        $this->url = tenantUrl($this->tenant, 'painel/dominio/disponibilidade');
    });

    it('diz que está livre quando o registro responde que não existe', function () {
        Http::fake(['rdap.registro.br/domain/novoendereco.com.br' => Http::response(['errorCode' => 404], 404)]);

        $this->actingAs($this->tenant->owner)->postJson($this->url, ['host' => 'https://WWW.NovoEndereco.com.br/loja'])
            ->assertOk()
            ->assertJsonPath('status', 'available')
            ->assertJsonPath('host', 'www.novoendereco.com.br')
            ->assertJsonFragment(['message' => 'novoendereco.com.br parece livre. A agência confirma no momento do registro.']);
    });

    it('mostra que já está registrado, com o vencimento', function () {
        Http::fake(['rdap.registro.br/domain/ocupado.com.br' => Http::response([
            'events' => [['eventAction' => 'registration', 'eventDate' => '2020-01-10T00:00:00Z'], ['eventAction' => 'expiration', 'eventDate' => '2027-03-05T00:00:00Z']],
        ])]);

        $this->actingAs($this->tenant->owner)->postJson($this->url, ['host' => 'www.ocupado.com.br'])
            ->assertOk()
            ->assertJsonPath('status', 'registered')
            ->assertJsonPath('expiresAt', '2027-03-05');
    });

    it('domínio internacional vai pelo rdap.org', function () {
        Http::fake(['rdap.org/domain/exemplo-livre.com' => Http::response([], 404)]);

        $this->actingAs($this->tenant->owner)->postJson($this->url, ['host' => 'exemplo-livre.com'])->assertJsonPath('status', 'available');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'rdap.org/domain/exemplo-livre.com'));
    });

    it('trata como livre o 404 que o cliente HTTP devolve como exceção (redirecionamento do rdap.org)', function () {
        Http::fake(['rdap.org/*' => fn () => throw new RequestException(new Illuminate\Http\Client\Response(new Response(404)))]);

        $this->actingAs($this->tenant->owner)->postJson($this->url, ['host' => 'exemplo-livre.com'])->assertJsonPath('status', 'available');
    });

    it('não afirma nada quando o registro não responde', function () {
        Http::fake(['rdap.registro.br/*' => Http::response('', 429)]);

        $this->actingAs($this->tenant->owner)->postJson($this->url, ['host' => 'qualquer.com.br'])
            ->assertOk()
            ->assertJsonPath('status', 'unknown');
    });

    it('avisa quando o domínio já está cadastrado na plataforma, sem consultar o registro', function () {
        verifiedDomain(TenantFactory::provisioned(plan: $this->plan, slug: 'bia'), 'www.bia.com.br');
        app(CurrentTenant::class)->set(null);
        Http::fake();

        $this->actingAs($this->tenant->owner)->postJson($this->url, ['host' => 'www.bia.com.br'])->assertJsonPath('status', 'in_use');
        Http::assertNothingSent();
    });

    it('recusa nome inválido, e guarda a resposta por alguns minutos', function () {
        $this->actingAs($this->tenant->owner)->postJson($this->url, ['host' => 'sem-ponto'])->assertStatus(422)->assertJsonValidationErrors('host');

        Http::fake(['rdap.registro.br/*' => Http::response([], 404)]);
        $this->actingAs($this->tenant->owner)->postJson($this->url, ['host' => 'cache.com.br'])->assertJsonPath('status', 'available');
        $this->actingAs($this->tenant->owner)->postJson($this->url, ['host' => 'www.cache.com.br'])->assertJsonPath('status', 'available');
        Http::assertSentCount(1);
    });

    it('só quem pode usar domínio próprio consulta', function () {
        app(AddOns::class)->revokeCourtesy($this->tenant);
        $this->plan->forceFill(['custom_domain_cents' => 1990])->save();
        Http::fake();

        $this->actingAs($this->tenant->owner)->postJson($this->url, ['host' => 'novo.com.br'])->assertForbidden();
        Http::assertNothingSent();
    });

    it('o pedido de registro é barrado quando o domínio já tem dono', function () {
        Http::fake(['rdap.registro.br/*' => Http::response(['events' => []])]);

        $this->actingAs($this->tenant->owner)
            ->post(tenantUrl($this->tenant, 'painel/dominio'), ['host' => 'jatemdono.com.br', 'register' => true])
            ->assertSessionHas('error');
        expect(TenantDomain::query()->where('host', 'jatemdono.com.br')->exists())->toBeFalse();

        // Quem já é dona cadastra normalmente, sem pedir registro.
        $this->actingAs($this->tenant->owner)
            ->post(tenantUrl($this->tenant, 'painel/dominio'), ['host' => 'jatemdono.com.br'])
            ->assertSessionHas('success');
    });

    it('com o RDAP fora do ar o pedido de registro segue, a agência confere depois', function () {
        Http::fake(['rdap.registro.br/*' => Http::response('', 503)]);

        $this->actingAs($this->tenant->owner)
            ->post(tenantUrl($this->tenant, 'painel/dominio'), ['host' => 'novinho.com.br', 'register' => true])
            ->assertSessionHas('success');
        expect(TenantDomain::query()->where('host', 'novinho.com.br')->value('status'))->toBe(DomainStatus::Requested);
    });
});
