@extends('layouts.estudio')

@section('title', __('Confirmar presença').' · '.$tenant->name)
@section('i18n', 'on')

@use('App\Enums\BookingStatus')

@php
    $waiting = $booking->status === BookingStatus::Confirmed && $start->isFuture();
    $en = \App\Http\Middleware\SetPublicLocale::current() === 'en';
@endphp

@section('content')
    <main class="mx-auto max-w-xl px-5 py-10 sm:py-16">
        <a href="{{ route('tenant.site') }}" class="text-sm text-ink-muted underline underline-offset-4">← {{ $tenant->name }}</a>
        <h1 class="mt-4 font-display text-4xl font-semibold">{{ __('Confirmar presença') }}</h1>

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
            <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                <dt class="text-ink-muted">{{ __('Serviço') }}</dt>
                <dd class="font-medium">{{ $booking->service->name }}</dd>
                <dt class="text-ink-muted">{{ __('Quando') }}</dt>
                <dd class="font-medium">{{ $start->translatedFormat($en ? 'l, M j, Y' : 'l, d/m/Y') }} {{ __('às') }} {{ $start->format('H:i') }}</dd>
                <dt class="text-ink-muted">{{ __('Nome') }}</dt>
                <dd>{{ $booking->customer->name }}</dd>
            </dl>

            @if ($booking->confirmed_by_client_at !== null && $waiting)
                <p class="font-medium text-success">✓ {{ __('Presença confirmada. Te esperamos!') }}</p>
            @elseif ($waiting)
                <form method="POST" action="{{ route('booking.confirm.store', ['token' => $booking->manage_token]) }}">
                    @csrf
                    <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">{{ __('Confirmo minha presença') }}</button>
                </form>
            @else
                <p class="text-sm text-ink-muted">{{ __('Este agendamento está como') }} <strong>{{ __($booking->status->label()) }}</strong> {{ __('e não precisa de confirmação.') }}</p>
            @endif
        </section>

        <p class="mt-6 text-sm text-ink-muted">
            {{ __('Não vai conseguir ir?') }}
            <a href="{{ route('booking.manage', ['token' => $booking->manage_token]) }}" class="underline underline-offset-4">{{ __('Remarcar ou cancelar') }}</a>
        </p>
    </main>
@endsection
