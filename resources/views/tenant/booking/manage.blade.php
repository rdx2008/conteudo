@extends('layouts.estudio')

@section('title', __('Seu agendamento').' · '.$tenant->name)
@section('i18n', 'on')

@use('App\Enums\BookingStatus')

@php
    $money = fn (int $cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
    $tone = [
        'warning' => 'bg-accent/15 text-ink',
        'success' => 'bg-success/15 text-success',
        'danger' => 'bg-danger/15 text-danger',
        'neutral' => 'bg-line text-ink-muted',
    ][$booking->status->tone()];
    $en = \App\Http\Middleware\SetPublicLocale::current() === 'en';
@endphp

@section('content')
    <main class="mx-auto max-w-xl px-5 py-10 sm:py-16">
        <a href="{{ route('tenant.site') }}" class="text-sm text-ink-muted underline underline-offset-4">← {{ $tenant->name }}</a>
        <h1 class="mt-4 font-display text-4xl font-semibold">{{ __('Seu agendamento') }}</h1>

        @if (session('success'))
            <div class="mt-6 rounded-xl border border-success/40 bg-success/10 px-4 py-3 text-sm" role="status">{{ session('success') }}</div>
        @endif

        @if ($errors->any())
            <div class="mt-6 rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm" role="alert">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <section class="mt-6 space-y-4 rounded-2xl border border-line bg-surface-raised p-6">
            <span class="inline-block rounded-full px-3 py-1 text-xs font-semibold {{ $tone }}">{{ __($booking->status->label()) }}</span>

            <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                <dt class="text-ink-muted">{{ __('Serviço') }}</dt>
                <dd class="font-medium">{{ $booking->service->name }}</dd>
                <dt class="text-ink-muted">{{ __('Quando') }}</dt>
                <dd class="font-medium">{{ $start->translatedFormat($en ? 'l, M j, Y' : 'l, d/m/Y') }}, {{ __(':inicio às :fim', ['inicio' => $start->format('H:i'), 'fim' => $end->format('H:i')]) }}</dd>
                <dt class="text-ink-muted">{{ __('Valor') }}</dt>
                <dd class="font-medium tabular-nums">{{ $money($booking->price_cents) }}</dd>
                @if ($booking->hasPartialPayment())
                    <dt class="text-ink-muted">{{ __('Sinal pago') }}</dt>
                    <dd class="font-medium tabular-nums text-success">{{ $money($booking->paid_cents) }} · {{ __('falta :valor no dia', ['valor' => $money($booking->price_cents - $booking->paid_cents)]) }}</dd>
                @endif
                <dt class="text-ink-muted">{{ __('Nome') }}</dt>
                <dd>{{ $booking->customer->name }}</dd>
            </dl>

            @if ($booking->status === BookingStatus::Pending)
                <p class="text-sm text-ink-muted">{{ __('A profissional vai confirmar o seu horário em breve.') }}</p>
            @elseif ($booking->status === BookingStatus::PendingPayment && $booking->payment_due_at)
                <p class="text-sm text-ink-muted">{{ __('Aguardando pagamento até :data. Depois disso o horário é liberado.', ['data' => $booking->payment_due_at->copy()->setTimezone($tenant->timezone)->format($en ? 'M j, H:i' : 'd/m H:i')]) }}</p>
            @endif

            @if ($canPay && $depositCents)
                <div class="grid gap-2 sm:grid-cols-2">
                    <form method="POST" action="{{ route('booking.pay', ['token' => $booking->manage_token]) }}">
                        @csrf
                        <input type="hidden" name="deposit" value="1">
                        <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">{{ __('Pagar sinal') }} · {{ $money($depositCents) }}</button>
                    </form>
                    <form method="POST" action="{{ route('booking.pay', ['token' => $booking->manage_token]) }}">
                        @csrf
                        <button type="submit" class="w-full rounded-lg border border-accent px-4 py-3 font-semibold text-accent">{{ __('Pagar tudo') }} · {{ $money($booking->price_cents) }}</button>
                    </form>
                </div>
                <p class="text-xs text-ink-muted">{{ __('Opcional: se preferir, pague tudo no dia do atendimento.') }}</p>
            @elseif ($canPay)
                <form method="POST" action="{{ route('booking.pay', ['token' => $booking->manage_token]) }}">
                    @csrf
                    <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">{{ $booking->hasPartialPayment() ? __('Pagar o restante').' · '.$money($booking->price_cents - $booking->paid_cents) : __('Pagar agora · Pix ou cartão') }}</button>
                </form>
            @elseif ($booking->payment_status === \App\Enums\PaymentStatus::Paid)
                <p class="text-sm font-medium text-success">{{ __('Pagamento confirmado.') }}</p>
            @endif
        </section>

        @if ($reviewUrl ?? null)
            <section class="mt-6 rounded-2xl border border-accent bg-accent/10 p-6" aria-labelledby="avaliar">
                <h2 id="avaliar" class="font-display text-2xl font-semibold">{{ __('Como foi o atendimento?') }}</h2>
                <p class="mt-2 text-sm">{{ __('Sua avaliação ajuda outras clientes a encontrar :nome nos anúncios.', ['nome' => $tenant->name]) }}</p>
                <a href="{{ $reviewUrl }}" class="mt-4 block w-full rounded-lg bg-accent px-4 py-3 text-center font-semibold text-accent-ink">{{ __('Avaliar atendimento') }}</a>
            </section>
        @endif

        @if ($booking->status === BookingStatus::ReschedulingPending && $proposed)
            <section class="mt-6 rounded-2xl border border-accent bg-accent/10 p-6" aria-labelledby="proposta">
                <h2 id="proposta" class="font-display text-2xl font-semibold">{{ __('Novo horário proposto') }}</h2>
                <p class="mt-2 text-sm">{{ __('A profissional sugeriu') }} <strong>{{ $proposed->translatedFormat($en ? 'l, M j' : 'l, d/m') }} {{ __('às') }} {{ $proposed->format('H:i') }}</strong>.</p>
                <form method="POST" action="{{ route('booking.accept', ['token' => $booking->manage_token]) }}" class="mt-4">
                    @csrf
                    <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">{{ __('Aceitar novo horário') }}</button>
                </form>
                <p class="mt-2 text-xs text-ink-muted">{{ __('Se não puder, cancele abaixo sem custo.') }}</p>
            </section>
        @endif

        @if ($preview !== null)
            <section class="mt-6 rounded-2xl border border-line p-6" aria-labelledby="cancelar">
                <h2 id="cancelar" class="font-display text-2xl font-semibold">{{ __('Cancelar') }}</h2>

                @if ($preview['retention_percent'] > 0)
                    <p class="mt-2 text-sm">
                        {{ __('Faltam menos de :horas horas. Pela política, :pct% fica retido e :min min voltam como crédito para um próximo atendimento.', ['horas' => $settings->cancelMinHours(), 'pct' => $preview['retention_percent'], 'min' => $preview['refunded_minutes']]) }}
                    </p>
                @elseif ($preview['covered_minutes'] > 0)
                    <p class="mt-2 text-sm">{{ __('O valor volta 100% como crédito para um próximo atendimento.') }}</p>
                @else
                    <p class="mt-2 text-sm text-ink-muted">{{ __('Cancelamento sem custo.') }}</p>
                @endif

                <form method="POST" action="{{ route('booking.cancel', ['token' => $booking->manage_token]) }}" class="mt-4 space-y-3">
                    @csrf
                    <label for="reason" class="text-sm font-medium">{{ __('Motivo') }} <span class="text-ink-muted">({{ __('opcional') }})</span></label>
                    <input id="reason" name="reason" type="text" maxlength="255" class="w-full rounded-lg border border-line bg-surface px-3 py-2.5 outline-none focus:border-accent">
                    <button type="submit" class="w-full rounded-lg border border-danger px-4 py-3 font-semibold text-danger">{{ __('Cancelar agendamento') }}</button>
                </form>
            </section>
        @endif

        <p class="mt-8 text-xs text-ink-muted">{{ __('Guarde este link: é por ele que você acompanha o agendamento.') }}</p>
    </main>
@endsection
