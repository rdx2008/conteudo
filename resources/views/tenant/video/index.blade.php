@extends('layouts.estudio')

@section('title', 'Vídeo chamada · '.$tenant->name)

@php
    $money = fn (int $cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
@endphp

@section('content')
    <main class="mx-auto max-w-3xl px-5 py-10 sm:py-16">
        <div class="flex items-center justify-between gap-4">
            <a href="{{ route('tenant.site') }}" class="text-sm text-ink-muted underline underline-offset-4">← {{ $tenant->name }}</a>
            <a href="{{ $customer ? route('account.index') : route('account.login') }}" class="text-sm underline underline-offset-4">{{ $customer ? 'Minha conta' : 'Entrar' }}</a>
        </div>
        <h1 class="mt-4 font-display text-4xl font-semibold">Vídeo chamada</h1>
        <p class="mt-2 text-ink-muted">Compre minutos e agende sessões por vídeo. A cobrança é em blocos de 15 minutos; o que não usar volta para a sua carteira.</p>

        @include('tenant.partials.flash')

        @if ($customer)
            <p class="mt-6 rounded-xl border border-line bg-surface-raised px-4 py-3">
                Seus minutos: <strong class="tabular-nums">{{ $balance }} min</strong>
            </p>
        @endif

        @if ($services->isNotEmpty())
            <section class="mt-8" aria-labelledby="agendar">
                <h2 id="agendar" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Agendar</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($services as $service)
                        <a href="{{ route('booking.index', ['servico' => $service->id]) }}" class="rounded-xl border border-line bg-surface-raised px-4 py-3 hover:border-accent">
                            <span class="font-medium">{{ $service->name }}</span>
                            <span class="block text-sm text-ink-muted">{{ $service->duration_minutes }} minutos de vídeo</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="mt-8" aria-labelledby="pacotes">
            <h2 id="pacotes" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Pacotes de minutos</h2>
            @if (! $canSell)
                <p class="mb-3 text-sm text-ink-muted">A compra online está indisponível no momento. Fale com {{ $tenant->name }}.</p>
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                @forelse ($packs as $pack)
                    <article class="flex flex-col rounded-2xl border border-line bg-surface-raised p-6">
                        <h3 class="font-display text-2xl font-semibold">{{ $pack->name }}</h3>
                        <p class="mt-1 text-3xl font-semibold tabular-nums">{{ $money($pack->price_cents) }}</p>
                        <p class="mt-2 text-sm">{{ $pack->minutes }} minutos · {{ $pack->validity_days > 0 ? 'vale '.$pack->validity_days.' dias' : 'sem validade' }}</p>
                        @if ($canSell)
                            <form method="POST" action="{{ route('video.packs.buy', $pack) }}" class="mt-auto space-y-3 pt-5">
                                @csrf
                                @if ($customer)
                                    <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">Comprar</button>
                                @else
                                    <details>
                                        <summary class="w-full cursor-pointer list-none rounded-lg bg-accent px-4 py-3 text-center font-semibold text-accent-ink">Comprar</summary>
                                        <div class="mt-4 space-y-3">
                                            @include('tenant.partials.buyer', ['prefix' => 'vp'.$pack->id])
                                            <button type="submit" class="w-full rounded-lg border border-accent px-4 py-3 font-semibold">Ir para o pagamento</button>
                                        </div>
                                    </details>
                                @endif
                            </form>
                        @endif
                    </article>
                @empty
                    <p class="text-ink-muted">Nenhum pacote de minutos à venda no momento.</p>
                @endforelse
            </div>
        </section>

        @if ($customer && $sessions->isNotEmpty())
            <section class="mt-8" aria-labelledby="sessoes">
                <h2 id="sessoes" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Minhas sessões</h2>
                <ul class="space-y-2">
                    @foreach ($sessions as $s)
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line bg-surface-raised px-4 py-3">
                            <span>
                                <span class="font-medium">{{ $s->booking->service->name }}</span>
                                <span class="block text-sm text-ink-muted">
                                    {{ $s->scheduled_start->copy()->setTimezone($tenant->timezone)->translatedFormat('D, d/m') }} às {{ $s->scheduled_start->copy()->setTimezone($tenant->timezone)->format('H:i') }}
                                    · {{ $s->status->label() }}@if (! $s->status->isOpen()) · {{ $s->minutes_consumed }} min cobrados @endif
                                </span>
                            </span>
                            @if ($s->status->isOpen())
                                <a href="{{ route('room.show', $s) }}" class="rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-accent-ink">Entrar na sala</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </main>
@endsection
