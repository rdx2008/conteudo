@extends('layouts.estudio')

@section('title', 'Pacotes · '.$tenant->name)

@php
    $money = fn (int $cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
@endphp

@section('content')
    <main class="mx-auto max-w-3xl px-5 py-10 sm:py-16">
        <a href="{{ route('tenant.site') }}" class="text-sm text-ink-muted underline underline-offset-4">← {{ $tenant->name }}</a>
        <h1 class="mt-4 font-display text-4xl font-semibold">Pacotes de horas</h1>
        <p class="mt-2 text-ink-muted">Compre créditos e agende quando quiser. Cada crédito vale 1 hora de atendimento.</p>

        @include('tenant.partials.flash')

        @if (! $canSell)
            <p class="mt-6 rounded-xl border border-line bg-surface-raised px-4 py-3 text-sm text-ink-muted">A compra online está indisponível no momento. Fale com {{ $tenant->name }}.</p>
        @endif

        <div class="mt-8 grid gap-4 sm:grid-cols-2">
            @forelse ($packages as $package)
                <article class="flex flex-col rounded-2xl border border-line bg-surface-raised p-6">
                    <h2 class="font-display text-2xl font-semibold">{{ $package->name }}</h2>
                    <p class="mt-1 text-3xl font-semibold tabular-nums">{{ $money($package->price_cents) }}</p>
                    <ul class="mt-4 space-y-1 text-sm">
                        <li class="st-mark">{{ $package->credits }} {{ $package->credits === 1 ? 'hora' : 'horas' }} de atendimento</li>
                        <li class="st-mark">{{ $package->validity_days > 0 ? 'Vale por '.$package->validity_days.' dias' : 'Sem prazo de validade' }}</li>
                        @if ($package->service_ids)
                            <li class="st-mark">Para: {{ collect($package->service_ids)->map(fn ($id) => $serviceNames[$id] ?? null)->filter()->implode(', ') }}</li>
                        @endif
                    </ul>
                    @if ($package->description)
                        <p class="mt-3 text-sm text-ink-muted">{{ $package->description }}</p>
                    @endif

                    @if ($canSell)
                        <form method="POST" action="{{ route('shop.packages.buy', $package) }}" class="mt-auto space-y-3 pt-5">
                            @csrf
                            @if ($customer)
                                @include('tenant.partials.buyer', ['prefix' => 'p'.$package->id])
                                <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">Comprar</button>
                            @else
                                <details class="group">
                                    <summary class="w-full cursor-pointer list-none rounded-lg bg-accent px-4 py-3 text-center font-semibold text-accent-ink">Comprar</summary>
                                    <div class="mt-4 space-y-3">
                                        @include('tenant.partials.buyer', ['prefix' => 'p'.$package->id])
                                        <button type="submit" class="w-full rounded-lg border border-accent px-4 py-3 font-semibold">Ir para o pagamento</button>
                                    </div>
                                </details>
                            @endif
                        </form>
                    @endif
                </article>
            @empty
                <p class="text-ink-muted">Nenhum pacote à venda no momento.</p>
            @endforelse
        </div>
    </main>
@endsection
