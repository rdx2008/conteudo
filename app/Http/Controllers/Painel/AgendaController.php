<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Scheduling\Availability;
use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\CalendarFeed;
use App\Domains\Scheduling\SchedulingException;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BookingPresenter;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agenda do painel (escopo T5): semana, pendências, criação e ações.
 */
final class AgendaController extends Controller
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly BookingService $bookings,
    ) {}

    public function index(Request $request): Response
    {
        $tenant = $this->current->getOrFail();
        $tz = $tenant->timezone;

        $anchor = $this->parseDate((string) $request->query('semana', ''), $tz) ?? CarbonImmutable::now($tz);
        $weekStart = $anchor->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
        $weekEnd = $weekStart->addWeek();

        $status = $request->query('status');
        $status = is_string($status) ? BookingStatus::tryFrom($status) : null;

        $weekBookings = Booking::query()
            ->with(['customer', 'service'])
            ->where('starts_at', '>=', $weekStart->utc())
            ->where('starts_at', '<', $weekEnd->utc())
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->orderBy('starts_at')
            ->get();

        $days = [];

        for ($day = $weekStart; $day->lt($weekEnd); $day = $day->addDay()) {
            $days[$day->toDateString()] = [
                'date' => $day->toDateString(),
                'label' => $day->translatedFormat('D'),
                'dayMonth' => $day->format('d/m'),
                'isToday' => $day->isSameDay(CarbonImmutable::now($tz)),
                'bookings' => [],
            ];
        }

        foreach ($weekBookings as $booking) {
            $summary = BookingPresenter::summary($booking, $tz);
            $days[$summary['date']]['bookings'][] = $summary;
        }

        $awaiting = Booking::query()
            ->with(['customer', 'service'])
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::PendingPayment, BookingStatus::ReschedulingPending])
            ->where('ends_at', '>', CarbonImmutable::now()->utc())
            ->orderBy('starts_at')
            ->limit(20)
            ->get()
            ->map(fn (Booking $b): array => BookingPresenter::summary($b, $tz))
            ->all();

        return Inertia::render('Painel/Agenda/Index', [
            'week' => [
                'start' => $weekStart->toDateString(),
                'label' => $weekStart->translatedFormat('d M').' – '.$weekEnd->subDay()->translatedFormat('d M Y'),
                'prev' => $weekStart->subWeek()->toDateString(),
                'next' => $weekStart->addWeek()->toDateString(),
                'today' => CarbonImmutable::now($tz)->toDateString(),
            ],
            'days' => array_values($days),
            'awaiting' => $awaiting,
            'filters' => ['status' => $status?->value],
            'statusOptions' => BookingStatus::options(),
            'services' => Service::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'duration_minutes', 'price_cents']),
            'customers' => Customer::query()->orderBy('name')->limit(500)->get(['id', 'name', 'phone', 'is_blocked']),
            'calendarUrl' => app(CalendarFeed::class)->url($this->current->getOrFail()),
        ]);
    }

    /** Agenda no celular: ativa (ou troca) o link secreto, ou desativa. */
    public function calendar(Request $request, CalendarFeed $feed): RedirectResponse
    {
        $tenant = $this->current->getOrFail();

        if ($request->boolean('disable')) {
            $feed->disable($tenant);

            return back()->with('success', 'Link da agenda desativado.');
        }

        $feed->enable($tenant);

        return back()->with('success', 'Link da agenda pronto. Adicione no seu celular.');
    }

    public function show(Booking $booking): Response
    {
        $tz = $this->current->getOrFail()->timezone;
        $booking->load(['customer', 'service', 'history.actor']);

        return Inertia::render('Painel/Agenda/Show', [
            'booking' => BookingPresenter::detail($booking, $tz),
            'cancelPreview' => $booking->status->occupiesSlot()
                ? $this->bookings->cancellationPreview($booking, byCustomer: false)
                : null,
            'balance' => app(Wallet::class)->balance($booking->customer),
        ]);
    }

    /** Horários livres de um serviço num dia (JSON para o formulário). */
    public function slots(Request $request): JsonResponse
    {
        $data = $request->validate([
            'service_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'ignore' => ['nullable', 'integer'],
        ]);

        $tenant = $this->current->getOrFail();
        $service = Service::query()->findOrFail($request->integer('service_id'));

        $slots = Availability::for($tenant)->slots($service, $data['date'], isset($data['ignore']) ? (int) $data['ignore'] : null);

        return response()->json([
            'slots' => array_map(fn (CarbonImmutable $s): string => $s->setTimezone($tenant->timezone)->format('H:i'), $slots),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer', 'required_without:new_customer.name'],
            'new_customer.name' => ['nullable', 'string', 'max:150', 'required_without:customer_id'],
            'new_customer.phone' => ['nullable', 'string', 'max:30'],
            'new_customer.email' => ['nullable', 'email', 'max:190'],
            'service_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'outside_hours' => ['boolean'],
            'use_credit' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $customer = isset($data['customer_id'])
            ? Customer::query()->findOrFail($request->integer('customer_id'))
            : $this->findOrCreateCustomer($data['new_customer']);

        $service = Service::query()->findOrFail($request->integer('service_id'));

        $booking = $this->bookings->create(
            customer: $customer,
            service: $service,
            startsAt: $this->localDateTime($data['date'], $data['time']),
            source: BookingSource::Panel,
            useCredit: (bool) ($data['use_credit'] ?? false),
            allowOutsideHours: (bool) ($data['outside_hours'] ?? false),
            actorId: $request->user()?->id,
            notes: $data['notes'] ?? null,
        );

        return to_route('painel.agenda.show', $booking)->with('success', 'Agendamento criado.');
    }

    public function action(Request $request, Booking $booking, string $action): RedirectResponse
    {
        $booking->load(['customer', 'service']);
        $actor = $request->user()?->id;

        $message = match ($action) {
            'approve' => $this->run(fn () => $this->bookings->approve($booking, $actor), 'Agendamento aprovado.'),
            'reject' => $this->run(fn () => $this->bookings->reject($booking, $actor, $this->reason($request)), 'Agendamento recusado.'),
            'cancel' => $this->run(fn () => $this->bookings->cancel($booking, $actor, byCustomer: false, reason: $this->reason($request)), 'Agendamento cancelado.'),
            'complete' => $this->run(fn () => $this->bookings->complete($booking, $actor), 'Atendimento concluído.'),
            'no-show' => $this->run(fn () => $this->bookings->noShow($booking, $actor), 'Falta registrada.'),
            'mark-paid' => $this->run(fn () => $this->bookings->markPaid($booking, $actor), 'Pagamento registrado.'),
            'propose' => $this->run(fn () => $this->bookings->propose($booking, $this->newStart($request), $actor), 'Proposta enviada. O cliente confirma pelo link.'),
            'reschedule' => $this->run(fn () => $this->bookings->reschedule(
                $booking,
                $this->newStart($request),
                $actor,
                byCustomer: false,
                allowOutsideHours: $request->boolean('outside_hours'),
            ), 'Agendamento remarcado.'),
            default => abort(404),
        };

        return back()->with('success', $message);
    }

    /** @param  callable(): void  $fn */
    private function run(callable $fn, string $message): string
    {
        $fn();

        return $message;
    }

    private function reason(Request $request): ?string
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        return $data['reason'] ?? null;
    }

    private function newStart(Request $request): CarbonImmutable
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
        ]);

        return $this->localDateTime($data['date'], $data['time']);
    }

    private function localDateTime(string $date, string $time): CarbonImmutable
    {
        $tz = $this->current->getOrFail()->timezone;
        $value = CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$time, $tz);

        if ($value === null) {
            throw new SchedulingException('Data ou horário inválido.');
        }

        return $value;
    }

    private function parseDate(string $value, string $tz): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $value, $tz) ?: null;
    }

    /** @param  array{name?: string|null, phone?: string|null, email?: string|null}  $input */
    private function findOrCreateCustomer(array $input): Customer
    {
        $email = isset($input['email']) ? mb_strtolower(trim($input['email'])) : null;

        if ($email !== null && $email !== '') {
            $existing = Customer::query()->where('email', $email)->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        return Customer::query()->create([
            'name' => (string) ($input['name'] ?? ''),
            'phone' => $input['phone'] ?? null,
            'email' => $email,
        ]);
    }

    /** @return list<string> */
    public static function actionNames(): array
    {
        return ['approve', 'reject', 'cancel', 'complete', 'no-show', 'mark-paid', 'propose', 'reschedule'];
    }
}
