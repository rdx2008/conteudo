@extends('layouts.estudio')

@section('title', 'VIP · '.$tenant->name)

@php
    $money = fn (int $cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
@endphp

@section('content')
    <main class="mx-auto max-w-3xl px-5 py-10 sm:py-16">
        <a href="{{ route('tenant.site') }}" class="text-sm text-ink-muted underline underline-offset-4">← {{ $tenant->name }}</a>
        <h1 class="mt-4 font-display text-4xl font-semibold">Planos VIP</h1>

        @include('tenant.partials.flash')

        @if ($current)
            <p class="mt-6 rounded-xl border border-success/40 bg-success/10 px-4 py-3 text-sm" role="status">
                Seu VIP <strong>{{ $current->plan->name }}</strong> vale até {{ $current->expires_at->copy()->setTimezone($tenant->timezone)->format('d/m/Y') }}.
                Renovar o mesmo plano soma o período ao final do atual.
            </p>
        @endif

        @if (! $canSell)
            <p class="mt-6 rounded-xl border border-line bg-surface-raised px-4 py-3 text-sm text-ink-muted">A assinatura online está indisponível no momento. Fale com {{ $tenant->name }}.</p>
        @endif

        <div class="mt-8 grid gap-4 sm:grid-cols-2">
            @forelse ($plans as $plan)
                <article class="flex flex-col rounded-2xl border border-line bg-surface-raised p-6">
                    <h2 class="font-display text-2xl font-semibold">{{ $plan->name }}</h2>
                    <p class="mt-1 text-3xl font-semibold tabular-nums">{{ $money($plan->price_cents) }}<span class="text-base font-normal text-ink-muted"> / {{ $plan->period_days }} dias</span></p>
                    <ul class="mt-4 space-y-1 text-sm">
                        @if ($plan->vault_access)
                            <li class="st-mark">Acesso aos packs exclusivos VIP</li>
                        @endif
                        @if ($plan->credits > 0)
                            <li class="st-mark">{{ $plan->credits }} {{ $plan->credits === 1 ? 'hora' : 'horas' }} de atendimento incluídas</li>
                        @endif
                        @if ($plan->service_ids)
                            <li class="st-mark">Créditos para: {{ collect($plan->service_ids)->map(fn ($id) => $serviceNames[$id] ?? null)->filter()->implode(', ') }}</li>
                        @endif
                    </ul>
                    @if ($plan->description)
                        <p class="mt-3 text-sm text-ink-muted">{{ $plan->description }}</p>
                    @endif

                    @if ($canSell)
                        <form method="POST" action="{{ route('shop.vip.buy', $plan) }}" class="mt-auto space-y-3 pt-5">
                            @csrf
                            @php($label = $current && $current->vip_plan_id === $plan->id ? 'Renovar' : 'Assinar')
                            @if ($customer)
                                @include('tenant.partials.buyer', ['prefix' => 'v'.$plan->id])
                                <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">{{ $label }}</button>
                            @else
                                <details>
                                    <summary class="w-full cursor-pointer list-none rounded-lg bg-accent px-4 py-3 text-center font-semibold text-accent-ink">{{ $label }}</summary>
                                    <div class="mt-4 space-y-3">
                                        @include('tenant.partials.buyer', ['prefix' => 'v'.$plan->id])
                                        <button type="submit" class="w-full rounded-lg border border-accent px-4 py-3 font-semibold">Ir para o pagamento</button>
                                    </div>
                                </details>
                            @endif
                        </form>
                    @endif
                </article>
            @empty
                <p class="text-ink-muted">Nenhum plano VIP disponível no momento.</p>
            @endforelse
        </div>
    </main>
@endsection
