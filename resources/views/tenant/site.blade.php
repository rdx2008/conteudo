@extends('layouts.public')

@section('title', $tenant->name)

@section('content')
    <main class="mx-auto max-w-3xl px-6 py-16">
        <header class="mb-12">
            <h1 class="font-display text-5xl font-semibold">{{ $tenant->name }}</h1>
            @if ($services->isNotEmpty() && $tenant->hasModule(\App\Enums\Module::Scheduling))
                <a href="{{ route('booking.index') }}" class="mt-6 inline-block rounded-lg bg-accent px-6 py-3 font-semibold text-accent-ink">Agendar horário</a>
            @endif
        </header>

        <section aria-labelledby="servicos">
            <h2 id="servicos" class="mb-6 text-sm font-semibold uppercase tracking-widest text-accent">Serviços</h2>

            @forelse ($services as $service)
                <article class="flex items-baseline justify-between border-b border-line py-4">
                    <div>
                        <h3 class="text-lg font-medium">{{ $service->name }}</h3>
                        <p class="text-sm text-ink-muted">{{ $service->duration_minutes }} min</p>
                    </div>
                    <p class="font-medium tabular-nums">R$ {{ number_format($service->price_cents / 100, 2, ',', '.') }}</p>
                </article>
            @empty
                <p class="text-ink-muted">Nenhum serviço publicado ainda.</p>
            @endforelse
        </section>

        @php($shop = array_filter([
            $tenant->hasModule(\App\Enums\Module::Packages) ? ['shop.packages', 'Pacotes de horas'] : null,
            $tenant->hasModule(\App\Enums\Module::Vip) ? ['shop.vip', 'Planos VIP'] : null,
            $tenant->hasModule(\App\Enums\Module::Streaming) ? ['video.index', 'Vídeo chamada'] : null,
            $tenant->hasModule(\App\Enums\Module::Vault) ? ['vault.index', 'Packs +18'] : null,
        ]))
        @if ($shop)
            <nav class="mt-12 flex flex-wrap gap-2" aria-label="Produtos">
                @foreach ($shop as [$route, $label])
                    <a href="{{ route($route) }}" class="rounded-lg border border-line px-4 py-2 text-sm hover:border-accent">{{ $label }}</a>
                @endforeach
            </nav>
        @endif

        <footer class="mt-16 flex gap-4 text-sm text-ink-muted">
            <a href="{{ route('account.login') }}" class="underline underline-offset-4">Minha conta</a>
            <a href="{{ route('login') }}" class="underline underline-offset-4">Área da profissional</a>
        </footer>
    </main>
@endsection
