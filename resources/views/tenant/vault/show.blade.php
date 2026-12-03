@extends('layouts.estudio')

@section('title', $item->title.' · '.$tenant->name)

@use('App\Enums\VaultAccessTier')

@php
    $money = fn (int $cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
@endphp

@section('content')
    <main class="mx-auto max-w-4xl px-5 py-10 sm:py-16">
        <a href="{{ route('vault.index') }}" class="text-sm text-ink-muted underline underline-offset-4">← Packs</a>

        <div class="mt-4 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="font-display text-4xl font-semibold">{{ $item->title }}</h1>
                <p class="mt-1 text-sm text-ink-muted">{{ $mediaCount }} {{ $mediaCount === 1 ? 'mídia' : 'mídias' }} · {{ $item->views }} visualizações</p>
            </div>
            @if ($customer)
                <form method="POST" action="{{ route('vault.favorite', $item) }}">
                    @csrf
                    <button type="submit" class="rounded-lg border border-line px-4 py-2 text-sm" aria-pressed="{{ $isFavorite ? 'true' : 'false' }}">
                        {{ $isFavorite ? '★ Favorito' : '☆ Favoritar' }}
                    </button>
                </form>
            @endif
        </div>

        @if ($item->description)
            <p class="mt-4 whitespace-pre-line">{{ $item->description }}</p>
        @endif

        @include('tenant.partials.flash')

        @if ($canView)
            <div class="mt-8 grid gap-4 sm:grid-cols-2" oncontextmenu="return false">
                @foreach ($media as $m)
                    @if ($m['type'] === 'image')
                        <img src="{{ $m['url'] }}" alt="" class="w-full rounded-xl" loading="lazy" draggable="false">
                    @elseif ($m['type'] === 'video')
                        <video src="{{ $m['url'] }}" controls controlslist="nodownload" preload="metadata" class="w-full rounded-xl"></video>
                    @else
                        <a href="{{ $m['url'] }}" target="_blank" rel="noopener noreferrer" class="flex items-center justify-center rounded-xl border border-line bg-surface-raised p-8 underline">Abrir mídia externa</a>
                    @endif
                @endforeach
            </div>
            <p class="mt-4 text-xs text-ink-muted">Os links das mídias valem por 30 minutos. Recarregue a página se expirarem.</p>
        @else
            <section class="mt-8 rounded-2xl border border-line bg-surface-raised p-6" aria-labelledby="liberar">
                <h2 id="liberar" class="font-display text-2xl font-semibold"><svg class="st-lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="3"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/><circle cx="12" cy="15.5" r="1.2"/></svg> Conteúdo bloqueado</h2>

                @if ($item->access_tier === VaultAccessTier::Vip)
                    <p class="mt-2 text-sm">Este pack é exclusivo para assinantes VIP.</p>
                    <a href="{{ route('shop.vip') }}" class="mt-4 inline-block rounded-lg bg-accent px-5 py-3 font-semibold text-accent-ink">Ver planos VIP</a>
                    @unless ($customer)
                        <p class="mt-3 text-sm"><a href="{{ route('account.login') }}" class="underline underline-offset-4">Já sou VIP: entrar</a></p>
                    @endunless
                @elseif ($canSell)
                    <p class="mt-2 text-sm">Libere este pack por <strong>{{ $money($item->price_cents) }}</strong>. Pagamento único por Pix ou cartão.</p>
                    <form method="POST" action="{{ route('vault.buy', $item) }}" class="mt-4 max-w-md space-y-3">
                        @csrf
                        @include('tenant.partials.buyer', ['prefix' => 'pk'])
                        <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">Comprar pack</button>
                    </form>
                @else
                    <p class="mt-2 text-sm text-ink-muted">A compra online está indisponível no momento. Fale com {{ $tenant->name }}.</p>
                @endif
            </section>
        @endif
    </main>
@endsection
