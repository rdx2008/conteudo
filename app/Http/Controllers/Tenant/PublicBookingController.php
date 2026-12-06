<?php

namespace App\Http\Controllers\Tenant;

use App\Domains\Directory\DirectoryListings;
use App\Domains\Monetization\CustomerAuth;
use App\Domains\Payments\Checkout;
use App\Domains\Scheduling\Availability;
use App\Domains\Scheduling\BookingService;
use App\Domains\Scheduling\SchedulingException;
use App\Domains\Scheduling\SchedulingSettings;
use App\Domains\Scheduling\Waitlist;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetPublicLocale;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Service;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Agendamento pelo site (escopo C2) e autoatendimento pelo link do
 * agendamento. Funciona sem JavaScript: cada passo é um GET.
 *
 * Nesta fase o cliente se identifica por nome, e-mail e telefone. O uso
 * de crédito exige login e entra com a área do cliente.
 */
final class PublicBookingController extends Controller
{
    private const DAYS_SHOWN = 14;

    public function __construct(
        private readonly CurrentTenant $current,
        private readonly BookingService $bookings,
        private readonly Checkout $checkout,
        private readonly CustomerAuth $auth,
        private readonly Wallet $wallet,
    ) {}

    public function index(Request $request): View
    {
        // Veio do diretório (link "Agendar" do anúncio): lembra até o envio.
        if ($request->query('utm_source') === 'diretorio') {
            $request->session()->put('booking_origin', 'diretorio');
        }

        $tenant = $this->current->getOrFail();
        $tz = $tenant->timezone;
        $services = Service::query()->where('is_active', true)->orderBy('name')->get();

        $service = $request->integer('servico') > 0
            ? $services->firstWhere('id', $request->integer('servico'))
            : null;

        $today = CarbonImmutable::now($tz)->startOfDay();
        $maxDays = min(self::DAYS_SHOWN, SchedulingSettings::for($tenant)->maxAdvanceDays() + 1);
        $days = [];
        $en = SetPublicLocale::current() === 'en';

        for ($i = 0; $i < $maxDays; $i++) {
            $day = $today->addDays($i);
            $days[] = [
                'date' => $day->toDateString(),
                'weekday' => $day->translatedFormat('D'),
                'label' => $day->format($en ? 'M j' : 'd/m'),
            ];
        }

        $date = (string) $request->query('data', '');
        $date = in_array($date, array_column($days, 'date'), true) ? $date : null;

        $slots = ($service !== null && $date !== null)
            ? array_map(fn (CarbonImmutable $s): string => $s->setTimezone($tz)->format('H:i'), Availability::for($tenant)->slots($service, $date))
            : [];

        $time = (string) $request->query('hora', '');
        $time = in_array($time, $slots, true) ? $time : null;

        $customer = $this->auth->current();

        $policy = SchedulingSettings::for($tenant);

        return view('tenant.booking.index', [
            'customer' => $customer,
            // Sinal opcional: só aparece se a profissional ligou e o
            // pagamento online está conectado. A cliente escolhe.
            'depositCents' => $service !== null && ! $service->is_video && $service->price_cents > 0
                && $policy->depositEnabled() && $this->checkout->isAvailable()
                ? min($service->price_cents, (int) round($service->price_cents * $policy->depositPercent() / 100))
                : null,
            // Saldo que vale para este serviço (crédito pode ser restrito).
            'creditMinutes' => $customer !== null && $service !== null
                ? $this->wallet->balance($customer, $service->is_video ? Wallet::KIND_VIDEO : Wallet::KIND_HOURS, $service->id)
                : 0,
            'tenant' => $tenant,
            'services' => $services,
            'service' => $service,
            'days' => $days,
            'date' => $date,
            'dateLabel' => $date !== null ? CarbonImmutable::createFromFormat('!Y-m-d', $date, $tz)?->translatedFormat($en ? 'l, F j' : 'l, d \d\e F') : null,
            'slots' => $slots,
            'time' => $time,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Campo invisível: só robôs preenchem.
        if (filled($request->input('website'))) {
            abort(422);
        }

        $logged = $this->auth->current();
        $identity = $logged !== null ? [] : [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['required', 'string', 'min:8', 'max:30'],
        ];

        $data = $request->validate([
            'service_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            ...$identity,
            'notes' => ['nullable', 'string', 'max:1000'],
            'use_credit' => ['nullable', 'boolean'],
            'pay_now' => ['nullable', 'in:later,deposit,full'],
        ], [], [
            'name' => 'nome',
            'phone' => 'telefone',
            'notes' => 'observações',
        ]);

        $tz = $this->current->getOrFail()->timezone;
        $service = Service::query()->where('is_active', true)->findOrFail($request->integer('service_id'));
        $startsAt = CarbonImmutable::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['time'], $tz)
            ?: throw new SchedulingException('Data ou horário inválido.');

        // Vídeo chamada usa os minutos da conta: precisa estar logado.
        if ($service->is_video && $logged === null) {
            throw new SchedulingException('Para agendar vídeo chamada, entre na sua conta: ela usa os seus minutos.');
        }

        $customer = $logged ?? Customer::fromPublicForm($data['email'], $data['name'], $data['phone'], 'agendamento');

        // Crédito só com login: quem usa o saldo precisa ser o dono dele.
        $useCredit = $logged !== null && $request->boolean('use_credit');

        $booking = $this->bookings->create(
            customer: $customer,
            service: $service,
            startsAt: $startsAt,
            source: BookingSource::Site,
            useCredit: $useCredit,
            notes: $data['notes'] ?? null,
        );

        // Cliente novo já fica com a conta aberta neste aparelho: volta e
        // remarca sem pedir link. E-mail que já existia não entra sozinho.
        if ($logged === null && $customer->wasRecentlyCreated) {
            $this->auth->login($customer);
        }

        if ($request->session()->pull('booking_origin') === 'diretorio') {
            $booking->forceFill(['origin' => 'diretorio'])->save();
        }

        // Pagamento antecipado com Asaas conectado: direto para o checkout.
        if ($booking->status === BookingStatus::PendingPayment && $this->checkout->canPayBooking($booking)) {
            $order = $this->checkout->orderForBooking($booking);

            return to_route('checkout.show', ['token' => $order->token])
                ->with('success', 'Horário reservado! Conclua o pagamento para garantir.');
        }

        // A cliente escolheu pagar o sinal ou tudo agora (opcional).
        $payNow = $data['pay_now'] ?? 'later';

        // Sinal desligado depois que a página abriu: não trava, fica para o dia.
        if ($payNow === 'deposit' && ! SchedulingSettings::for($this->current->getOrFail())->depositEnabled()) {
            $payNow = 'later';
        }

        if ($payNow !== 'later' && $this->checkout->canPayBooking($booking)) {
            $order = $this->checkout->orderForBooking($booking, deposit: $payNow === 'deposit');

            return to_route('checkout.show', ['token' => $order->token])
                ->with('success', 'Horário reservado! Falta só o pagamento.');
        }

        return to_route('booking.manage', ['token' => $booking->manage_token])
            ->with('success', 'Agendamento recebido!');
    }

    /** Lista de espera: a cliente pede aviso se abrir horário daquele serviço e dia. */
    public function waitlist(Request $request): RedirectResponse
    {
        if (filled($request->input('website'))) {
            abort(422);
        }

        $logged = $this->auth->current();
        $identity = $logged !== null ? [] : [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['required', 'string', 'min:8', 'max:30'],
        ];

        $data = $request->validate([
            'service_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            ...$identity,
        ], [], ['name' => 'nome', 'phone' => 'telefone']);

        $service = Service::query()->where('is_active', true)->findOrFail((int) $data['service_id']);
        $customer = $logged ?? Customer::fromPublicForm($data['email'], $data['name'], $data['phone'], 'lista-de-espera');

        app(Waitlist::class)->join($customer, $service, $data['date']);

        return back()->with('success', 'Combinado! Avisamos você assim que abrir um horário neste dia.');
    }

    public function manage(string $token): View
    {
        $booking = $this->findByToken($token);
        $tz = $this->current->getOrFail()->timezone;
        $policy = SchedulingSettings::for($this->current->getOrFail());
        $canPay = $this->checkout->canPayBooking($booking);

        return view('tenant.booking.manage', [
            'tenant' => $this->current->getOrFail(),
            'booking' => $booking,
            'start' => $booking->starts_at->copy()->setTimezone($tz),
            'end' => $booking->ends_at->copy()->setTimezone($tz),
            'proposed' => $booking->proposed_starts_at?->copy()->setTimezone($tz),
            'preview' => $booking->status->occupiesSlot() ? $this->bookings->cancellationPreview($booking, byCustomer: true) : null,
            'settings' => $policy,
            'canPay' => $canPay,
            'depositCents' => $canPay && $booking->paid_cents === 0 && $policy->depositEnabled()
                ? $booking->depositCents($policy->depositPercent())
                : null,
            'reviewUrl' => app(DirectoryListings::class)->reviewUrl($booking),
        ]);
    }

    public function cancel(Request $request, string $token): RedirectResponse
    {
        $booking = $this->findByToken($token);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $this->bookings->cancel($booking, null, byCustomer: true, reason: $data['reason'] ?? null);

        return back()->with('success', 'Agendamento cancelado.');
    }

    public function accept(string $token): RedirectResponse
    {
        $this->bookings->acceptProposal($this->findByToken($token));

        return back()->with('success', 'Novo horário confirmado.');
    }

    /**
     * Confirmação de presença pelo link do lembrete (escopo T15). O GET só
     * mostra a página: a prévia de link do WhatsApp abre a URL sozinha e
     * não pode confirmar no lugar do cliente.
     */
    public function confirmShow(string $token): View
    {
        $booking = $this->findByToken($token);
        $tenant = $this->current->getOrFail();

        return view('tenant.booking.confirm', [
            'tenant' => $tenant,
            'booking' => $booking,
            'start' => $booking->starts_at->copy()->setTimezone($tenant->timezone),
        ]);
    }

    public function confirmStore(string $token): RedirectResponse
    {
        $this->bookings->confirmAttendance($this->findByToken($token));

        return back()->with('success', 'Presença confirmada! Até lá. 💆');
    }

    private function findByToken(string $token): Booking
    {
        return Booking::query()
            ->with(['customer', 'service'])
            ->where('manage_token', $token)
            ->firstOrFail();
    }
}
