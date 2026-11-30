<?php

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\TenantStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Visão geral no layout novo: séries dos gráficos, serviços e clientes
| que mais saem, taxas e o sino de pendências no cabeçalho.
*/

beforeEach(function () {
    $this->travelTo(local('2026-12-15 10:00'));
    $this->owner = User::factory()->create();
    $this->tenant = agendaTenant(slug: 'ana');
    $this->tenant->members()->attach($this->owner->id, ['role' => 'owner']);
    $this->relax = Service::factory()->create(['name' => 'Relaxante', 'duration_minutes' => 60, 'price_cents' => 10000]);
    $this->stone = Service::factory()->create(['name' => 'Pedras', 'duration_minutes' => 60, 'price_cents' => 20000]);
    $this->carla = Customer::factory()->create(['name' => 'Carla']);
    $this->duda = Customer::factory()->create(['name' => 'Duda']);
    $this->actingAs($this->owner);
});

function metricBooking(Service $service, Customer $customer, string $when, BookingStatus $status, bool $paid = false): Booking
{
    $start = local($when);

    return Booking::query()->create([
        'customer_id' => $customer->id,
        'service_id' => $service->id,
        'starts_at' => $start,
        'ends_at' => $start->addHour(),
        'status' => $status,
        'payment_status' => $paid ? PaymentStatus::Paid : PaymentStatus::Unpaid,
        'price_cents' => $service->price_cents,
        'paid_cents' => $paid ? $service->price_cents : 0,
        'source' => BookingSource::Site,
    ]);
}

it('monta as séries mensais, o faturamento e os serviços mais pedidos', function () {
    metricBooking($this->relax, $this->carla, '2026-12-02 10:00', BookingStatus::Completed, paid: true);
    metricBooking($this->relax, $this->carla, '2026-12-03 10:00', BookingStatus::Completed, paid: true);
    metricBooking($this->stone, $this->duda, '2026-12-04 10:00', BookingStatus::Cancelled);
    metricBooking($this->stone, $this->duda, '2026-11-10 10:00', BookingStatus::Completed, paid: true);
    metricBooking($this->relax, $this->duda, '2026-12-20 10:00', BookingStatus::Confirmed);

    $this->get(tenantUrl($this->tenant, 'painel'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Painel/Dashboard')
            ->has('metrics.activity.monthly.labels', 12)
            ->where('metrics.activity.monthly.labels.11', 'dez')
            ->where('metrics.activity.monthly.requests.11', 4)
            ->where('metrics.activity.monthly.completed.11', 2)
            ->where('metrics.activity.monthly.cancelled.11', 1)
            ->where('metrics.activity.monthly.completed.10', 1)
            ->has('metrics.activity.daily.labels', 14)
            ->has('metrics.activity.weekly.labels', 12)
            ->where('metrics.revenue.values.11', 20000)
            ->where('metrics.revenue.values.10', 20000)
            ->where('metrics.topServices.0.name', 'Relaxante')
            ->where('metrics.topServices.0.count', 3)
            ->where('metrics.topCustomers.0.name', 'Carla')
            ->where('metrics.topCustomers.0.visits', 2)
            ->has('metrics.spark.bookings', 14)
            ->where('metrics.rates.cancellation', 25)
            ->has('metrics.recent', 5));
});

it('não manda gráficos quando a agenda está bloqueada', function () {
    $this->tenant->forceFill(['status' => TenantStatus::Suspended])->save();

    $this->get(tenantUrl($this->tenant, 'painel'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('metrics', null)->where('painelAlerts', null));
});

it('mostra no sino os pedidos esperando resposta', function () {
    metricBooking($this->relax, $this->carla, '2026-12-16 10:00', BookingStatus::Pending);
    metricBooking($this->relax, $this->duda, '2026-12-17 10:00', BookingStatus::Confirmed);

    $this->get(tenantUrl($this->tenant, 'painel/clientes'))
        ->assertInertia(fn (Assert $page) => $page->where('painelAlerts.awaiting', 1));
});
