@extends('layouts.estudio')

@section('title', 'Packs · '.$tenant->name)

@use('App\Enums\VaultAccessTier')

@php
    $money = fn (int $cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
@endphp

@section('content')
    <main class="mx-auto max-w-5xl px-5 py-10 sm:py-16">
        <div class="flex items-center justify-between gap-4">
            <a href="{{ route('tenant.site') }}" class="text-sm text-ink-muted underline underline-offset-4">← {{ $tenant->name }}</a>
            <a href="{{ $customer ? route('account.index') : route('account.login') }}" class="text-sm underline underline-offset-4">{{ $customer ? 'Minha conta' : 'Entrar' }}</a>
        </div>
        <h1 class="mt-4 font-display text-4xl font-semibold">Packs</h1>

        @include('tenant.partials.flash')

        <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($items as $item)
                <a href="{{ route('vault.show', $item) }}" class="group overflow-hidden rounded-2xl border border-line bg-surface-raised hover:border-accent">
                    <div class="relative aspect-[4/5] bg-line/60">
                        @if ($previews[$item->id])
                            <img src="{{ $previews[$item->id] }}" alt="" class="h-full w-full object-cover" loading="lazy">
                        @else
                            <div class="flex h-full items-center justify-center text-4xl" aria-hidden="true"><svg class="st-lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="3"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/><circle cx="12" cy="15.5" r="1.2"/></svg></div>
                        @endif
                        @if ($item->is_pinned)
                            <span class="absolute left-3 top-3 rounded-full bg-accent px-2 py-0.5 text-xs font-semibold text-accent-ink">Destaque</span>
                        @endif
                    </div>
                    <div class="p-4">
                        <h2 class="font-medium">{{ $item->title }}</h2>
                        <p class="mt-1 text-sm text-ink-muted">
                            {{ $item->media_count }} {{ $item->media_count === 1 ? 'mídia' : 'mídias' }} ·
                            @if ($unlocked[$item->id])
                                <span class="text-success">liberado</span>
                            @elseif ($item->access_tier === VaultAccessTier::Purchase)
                                {{ $money($item->price_cents) }}
                            @else
                                {{ $item->access_tier->label() }}
                            @endif
                        </p>
                    </div>
                </a>
            @empty
                <p class="text-ink-muted">Nenhum pack publicado ainda.</p>
            @endforelse
        </div>
    </main>
@endsection
