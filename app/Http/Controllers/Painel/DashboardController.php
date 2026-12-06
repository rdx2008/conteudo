<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Dashboard\DashboardMetrics;
use App\Domains\Growth\Onboarding;
use App\Domains\Safety\SafetyCheckIns;
use App\Enums\BookingStatus;
use App\Enums\Module;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BookingPresenter;
use App\Models\Booking;
use App\Models\Service;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Visão geral (escopo T1): hoje, pendências, faturamento do mês e
 * próximos atendimentos.
 */
final class DashboardController extends Controller
{
    public function __invoke(CurrentTenant $current, DashboardMetrics $metrics, Onboarding $onboarding): Response
    {
        $tenant = $current->getOrFail();
        $tz = $tenant->timezone;
        $now = CarbonImmutable::now($tz);
        $hasAgenda = $tenant->hasModule(Module::Scheduling);

        $today = $hasAgenda ? Booking::query()
            ->with(['customer', 'service'])
            ->whereIn('status', BookingStatus::activeValues())
            ->where('starts_at', '>=', $now->startOfDay()->utc())
            ->where('starts_at', '<', $now->endOfDay()->utc())
            ->orderBy('starts_at')
            ->get() : collect();

        $upcoming = $hasAgenda ? Booking::query()
            ->with(['customer', 'service'])
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Pending])
            ->where('starts_at', '>=', $now->endOfDay()->utc())
            ->orderBy('starts_at')
            ->limit(5)
            ->get() : collect();

        $monthStart = $now->startOfMonth()->utc();
        $monthEnd = $now->endOfMonth()->utc();

        return Inertia::render('Painel/Dashboard', [
            'hasAgenda' => $hasAgenda,
            'stats' => [
                'plan' => $tenant->plan?->name,
                'services' => Service::query()->where('is_active', true)->count(),
                'today' => $today->count(),
                'awaiting' => $hasAgenda ? Booking::query()
                    ->whereIn('status', [BookingStatus::Pending, BookingStatus::PendingPayment, BookingStatus::ReschedulingPending])
                    ->where('ends_at', '>', now())
                    ->count() : 0,
                // Recebido no mês: agendamentos pagos com atendimento no mês.
                'monthRevenueCents' => $hasAgenda ? (int) Booking::query()
                    ->where('payment_status', PaymentStatus::Paid)
                    ->whereNotIn('status', [BookingStatus::Cancelled, BookingStatus::Rejected, BookingStatus::Expired])
                    ->whereBetween('starts_at', [$monthStart, $monthEnd])
                    ->sum('paid_cents') : 0,
                'monthCompleted' => $hasAgenda ? Booking::query()
                    ->where('status', BookingStatus::Completed)
                    ->whereBetween('starts_at', [$monthStart, $monthEnd])
                    ->count() : 0,
            ],
            'metrics' => $hasAgenda ? $metrics->build($tenant) : null,
            'onboarding' => $onboarding->for($tenant),
            'safetyUrl' => ($open = app(SafetyCheckIns::class)->current()) !== null ? SafetyCheckIns::url($tenant, $open) : null,
            'today' => $today->map(fn (Booking $b): array => BookingPresenter::summary($b, $tz))->all(),
            'upcoming' => $upcoming->map(fn (Booking $b): array => BookingPresenter::summary($b, $tz))->all(),
        ]);
    }
}
