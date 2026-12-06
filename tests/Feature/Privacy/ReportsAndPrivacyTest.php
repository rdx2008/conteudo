<?php

use App\Domains\Monetization\CustomerAuth;
use App\Domains\Platform\Impersonation;
use App\Domains\Platform\TenantLifecycle;
use App\Domains\Privacy\TenantRetention;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Fase 8: relatórios (T16), LGPD e auditoria.
*/

beforeEach(function () {
    // A anonimização apaga pastas do tenant: nunca no disco de verdade.
    Storage::fake('public');
    Storage::fake('local');
    $this->travelTo(local('2026-12-15 10:00'));
    $this->owner = User::factory()->create(['email' => 'ana@exemplo.test']);
    $this->tenant = agendaTenant(slug: 'ana');
    $this->tenant->members()->attach($this->owner->id, ['role' => 'owner']);
    $this->tenant->forceFill(['owner_user_id' => $this->owner->id])->save();
    $this->service = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 15000]);
    $this->carla = Customer::factory()->create(['name' => 'Carla', 'email' => 'carla@exemplo.test', 'phone' => '11988887777']);
});

function reportBooking(Customer $customer, string $when, BookingStatus $status, bool $paid = false): Booking
{
    $start = local($when);

    return Booking::query()->create([
        'customer_id' => $customer->id,
        'service_id' => test()->service->id,
        'starts_at' => $start,
        'ends_at' => $start->addHour(),
        'status' => $status,
        'payment_status' => $paid ? PaymentStatus::Paid : PaymentStatus::Unpaid,
        'price_cents' => 15000,
        'paid_cents' => $paid ? 15000 : 0,
        'source' => BookingSource::Site,
    ]);
}

function paidSale(Customer $customer, string $type, string $description, int $cents, string $paidAt): Order
{
    $order = Order::query()->create([
        'customer_id' => $customer->id,
        'number' => 'P'.random_int(1000, 9999),
        'status' => OrderStatus::Paid,
        'total_cents' => $cents,
        'paid_at' => local($paidAt),
    ]);
    $order->items()->create(['purchasable_type' => $type, 'purchasable_id' => 1, 'description' => $description, 'amount_cents' => $cents]);

    return $order;
}

function enterAccount(Customer $customer): void
{
    test()->post(app(CustomerAuth::class)->loginUrl($customer))->assertRedirect('/conta');
}

/* ── Relatórios ──────────────────────────────────────────── */

it('mostra faturamento, ocupação e status no período', function () {
    reportBooking($this->carla, '2026-12-14 10:00', BookingStatus::Completed, paid: true);
    reportBooking($this->carla, '2026-12-10 10:00', BookingStatus::Completed, paid: true);
    reportBooking($this->carla, '2026-12-11 10:00', BookingStatus::NoShow);
    reportBooking($this->carla, '2026-11-01 10:00', BookingStatus::Completed, paid: true); // fora dos 7 dias
    $booking = reportBooking($this->carla, '2026-12-12 14:00', BookingStatus::Completed, paid: true);
    paidSale($this->carla, 'package', 'Pacote 5 horas', 50000, '2026-12-13 09:00');
    paidSale($this->carla, 'booking', 'Atendimento pago online', 15000, '2026-12-12 09:00'); // já conta no atendimento

    $this->actingAs($this->owner)
        ->get(tenantUrl($this->tenant, 'painel/relatorios?dias=7'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Painel/Reports/Index')
            ->where('period.preset', 7)
            ->where('period.from', '2026-12-09')
            ->where('report.kpis.bookingRevenue', 45000)
            ->where('report.kpis.salesRevenue', 50000)
            ->where('report.kpis.revenue', 95000)
            ->where('report.kpis.completed', 3)
            ->where('report.kpis.noShows', 1)
            ->where('report.kpis.avgTicket', 15000)
            ->where('report.kpis.occupancy', fn (int $v) => $v > 0 && $v < 100)
            ->has('report.revenueSeries.values', 7)
            ->where('report.byStatus.0.count', 3)
            ->where('report.salesByType.0.label', 'Pacote de horas')
            ->where('report.topCustomers.0.name', 'Carla')
            ->where('report.topCustomers.0.visits', 3));

    expect($booking->exists)->toBeTrue();
});

it('aceita período personalizado e recusa intervalo inválido', function () {
    $this->actingAs($this->owner)
        ->get(tenantUrl($this->tenant, 'painel/relatorios?de=2026-11-01&ate=2026-11-30'))
        ->assertInertia(fn (Assert $page) => $page->where('period.preset', null)->where('period.from', '2026-11-01')->has('report.revenueSeries.values', 30));

    $this->actingAs($this->owner)
        ->get(tenantUrl($this->tenant, 'painel/relatorios?de=2026-12-01&ate=2026-11-01'))
        ->assertInertia(fn (Assert $page) => $page->where('period.preset', 30));
});

it('exporta clientes e faturamento em CSV no padrão do Excel', function () {
    $evil = Customer::factory()->create(['name' => '=HYPERLINK("x")', 'email' => 'mal@exemplo.test']);
    reportBooking($this->carla, '2026-12-14 10:00', BookingStatus::Completed, paid: true);
    paidSale($this->carla, 'vip_plan', 'VIP mensal', 9900, '2026-12-13 09:00');
    paidSale($this->carla, 'booking', 'Atendimento', 15000, '2026-12-14 09:00');

    $customers = $this->actingAs($this->owner)->get(tenantUrl($this->tenant, 'painel/relatorios/clientes.csv'));
    $customers->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $csv = $customers->streamedContent();

    expect($csv)->toStartWith("\u{FEFF}Nome;E-mail;WhatsApp")
        ->toContain('Carla;carla@exemplo.test;11988887777')
        ->toContain(';1;150,00;2026-12-14;')
        ->toContain("'=HYPERLINK")
        ->and($evil->exists)->toBeTrue();

    $revenue = $this->actingAs($this->owner)->get(tenantUrl($this->tenant, 'painel/relatorios/faturamento.csv?dias=7'))->streamedContent();

    expect($revenue)->toContain('Atendimento;Relaxante;Carla;150,00')
        ->toContain('"Plano VIP";"VIP mensal";Carla;99,00')
        ->and(substr_count($revenue, "\n"))->toBe(3); // cabeçalho + 2 linhas
});

/* ── LGPD pela profissional ──────────────────────────────── */

it('exporta os dados da cliente em JSON e registra na auditoria', function () {
    reportBooking($this->carla, '2026-12-14 10:00', BookingStatus::Completed, paid: true);

    $this->actingAs($this->owner)
        ->get(tenantUrl($this->tenant, 'painel/clientes/'.$this->carla->id.'/dados'))
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="dados-cliente-'.$this->carla->id.'.json"')
        ->assertJsonPath('cadastro.nome', 'Carla')
        ->assertJsonPath('agendamentos.0.servico', 'Relaxante')
        ->assertJsonPath('agendamentos.0.pago', 150);

    expect(AuditLog::query()->where('action', 'customer.exported')->where('entity_id', $this->carla->id)->exists())->toBeTrue();
});

it('apaga de vez a cliente sem histórico financeiro', function () {
    $nova = Customer::factory()->create(['name' => 'Nova']);

    $this->actingAs($this->owner)
        ->delete(tenantUrl($this->tenant, 'painel/clientes/'.$nova->id), ['confirm' => '1'])
        ->assertRedirect()
        ->assertSessionHas('success', 'Cliente excluída.');

    expect(Customer::query()->find($nova->id))->toBeNull()
        ->and(AuditLog::query()->where('action', 'customer.erased')->value('after'))->toMatchArray(['resultado' => 'deleted']);
});

it('anonimiza a cliente com histórico e limpa as mensagens enviadas a ela', function () {
    $booking = reportBooking($this->carla, '2026-12-14 10:00', BookingStatus::Completed, paid: true);
    $booking->forceFill(['notes' => 'alergia a óleo'])->save();
    MessageLog::query()->create([
        'tenant_id' => $this->tenant->id, 'channel' => 'whatsapp', 'event' => 'booking.created', 'audience' => 'customer',
        'recipient' => '5511988887777', 'body' => 'Olá Carla', 'status' => 'sent',
    ]);

    $this->actingAs($this->owner)
        ->delete(tenantUrl($this->tenant, 'painel/clientes/'.$this->carla->id))
        ->assertSessionHasErrors('confirm');

    $this->actingAs($this->owner)->delete(tenantUrl($this->tenant, 'painel/clientes/'.$this->carla->id), ['confirm' => '1']);

    $carla = $this->carla->refresh();
    expect($carla->name)->toBe('Cliente removida')
        ->and($carla->email)->toBeNull()
        ->and($carla->phone)->toBeNull()
        ->and($carla->is_blocked)->toBeTrue()
        ->and($carla->anonymized_at)->not->toBeNull()
        ->and($booking->refresh()->notes)->toBeNull()
        ->and($booking->paid_cents)->toBe(15000)
        ->and(MessageLog::query()->value('body'))->toBe('[removido]');
});

/* ── LGPD pela cliente ───────────────────────────────────── */

it('registra o aceite de WhatsApp no agendamento pelo site', function () {
    auth()->logout();

    $this->post(tenantUrl($this->tenant, 'agendar'), [
        'service_id' => $this->service->id, 'date' => '2026-12-16', 'time' => '10:00',
        'name' => 'Bia', 'email' => 'bia@exemplo.test', 'phone' => '11977776666',
    ])->assertRedirect();

    $bia = Customer::query()->where('email', 'bia@exemplo.test')->sole();
    expect($bia->whatsapp_consent_at)->not->toBeNull()->and($bia->whatsapp_consent_source)->toBe('agendamento');
});

it('a cliente recusa o WhatsApp, baixa os dados e exclui a conta', function () {
    auth()->logout();
    enterAccount($this->carla);

    $this->get(tenantUrl($this->tenant, 'conta'))->assertOk()->assertSee('Meus dados e privacidade');

    $this->post(tenantUrl($this->tenant, 'conta/whatsapp'), ['aceitar' => '0'])->assertSessionHas('success');
    expect($this->carla->refresh()->whatsapp_opt_out_at)->not->toBeNull()
        ->and($this->carla->whatsappPhone())->toBeNull();

    $this->get(tenantUrl($this->tenant, 'conta/meus-dados'))->assertOk()->assertJsonPath('cadastro.email', 'carla@exemplo.test');

    $this->delete(tenantUrl($this->tenant, 'conta'), ['confirm' => '1'])->assertRedirect();

    expect(Customer::query()->find($this->carla->id))->toBeNull();
    $this->get(tenantUrl($this->tenant, 'conta'))->assertRedirect();
});

/* ── Retenção e auditoria ────────────────────────────────── */

it('anonimiza a profissional cancelada há mais de 90 dias', function () {
    reportBooking($this->carla, '2026-12-01 10:00', BookingStatus::Completed, paid: true);
    app(TenantLifecycle::class)->cancel($this->tenant->refresh(), 'teste');

    $this->travel(80)->days();
    expect(app(TenantRetention::class)->run())->toBe(0);

    $this->travel(11)->days();
    $this->artisan('privacy:retention')->assertSuccessful();

    app(CurrentTenant::class)->set($this->tenant);
    expect($this->tenant->refresh()->anonymized_at)->not->toBeNull()
        ->and($this->carla->refresh()->name)->toBe('Cliente removida')
        ->and(AuditLog::query()->where('action', 'tenant.anonymized')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'tenant.status')->where('tenant_id', $this->tenant->id)->count())->toBeGreaterThanOrEqual(1);
});

it('o admin entra como a profissional com link de uso único e aviso no painel', function () {
    $admin = User::factory()->create(['is_super_admin' => true, 'email' => 'admin@agencia.test']);
    auth()->logout();

    $link = app(Impersonation::class)->link($admin, $this->tenant);

    $this->get($link)->assertRedirect('/painel');
    $this->assertAuthenticatedAs($this->owner);

    $this->get(tenantUrl($this->tenant, 'painel'))
        ->assertInertia(fn (Assert $page) => $page->where('impersonatedBy', 'admin@agencia.test'));

    expect(AuditLog::query()->where('action', 'tenant.impersonate')->value('actor_label'))->toBe('admin@agencia.test');

    // Segundo uso do mesmo link: recusado.
    $this->post(tenantUrl($this->tenant, 'painel/sair-do-modo-admin'))->assertRedirect();
    $this->get($link)->assertForbidden();

    expect(fn () => app(Impersonation::class)->link($this->owner, $this->tenant))->toThrow(LogicException::class);
});

it('mostra a auditoria no admin', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);
    app(TenantLifecycle::class)->suspend($this->tenant, 'teste');

    $this->actingAs($admin)->get(hostUrl('admin', 'audit-logs'))->assertOk()->assertSee('Status da profissional');
});
