@extends('layouts.luxe')

@section('title', 'Diretório de profissionais · '.config('app.name'))
@section('description', 'Encontre profissionais de massagem perto de você e agende direto pelo site de cada uma.')

@section('content')
    <header class="lx-header" data-lx-header>
        <a href="{{ route('directory.home') }}" class="lx-brand"><span>Diretório</span></a>
        <nav class="lx-nav" data-lx-nav aria-label="Principal">
            <a href="#anuncios">Profissionais</a>
            <a href="https://{{ config('platform.hosts.platform') }}" class="lx-nav-cta">Anuncie aqui</a>
        </nav>
        <button type="button" class="lx-burger" data-lx-burger aria-label="Abrir menu">☰</button>
    </header>

    <x-luxe.hero
        :image="asset('site-assets/casal-neon.webp')"
        eyebrow="Diretório da rede"
        title="Encontre a sua"
        highlight="experiência"
        lead="Profissionais selecionadas, com agenda online e atendimento discreto. Escolha a cidade e o estilo."
        next="anuncios"
    >
        <a href="#anuncios" class="lx-btn lx-btn-gold">✦ Ver profissionais</a>
    </x-luxe.hero>

    <section class="lx-section" id="anuncios">
        <span class="lx-kicker"><b>✦</b> Profissionais</span>
        <h2 class="lx-title">{{ $listings->total() }} {{ $listings->total() === 1 ? 'anúncio' : 'anúncios' }}</h2>

        <form method="GET" action="{{ route('directory.home') }}#anuncios" class="lx-filters" data-autosubmit>
            <label class="sr-only" for="f-cidade">Cidade</label>
            <select id="f-cidade" name="cidade" onchange="this.form.bairro && (this.form.bairro.value=''); this.form.submit()">
                <option value="">Todas as cidades</option>
                @foreach ($cities as $city)
                    <option value="{{ $city->slug }}" @selected($filters['cidade'] === $city->slug)>{{ $city->label() }}</option>
                @endforeach
            </select>
            @if ($neighborhoods->isNotEmpty())
                <label class="sr-only" for="f-bairro">Bairro</label>
                <select id="f-bairro" name="bairro" onchange="this.form.submit()">
                    <option value="">Todos os bairros</option>
                    @foreach ($neighborhoods as $n)
                        <option value="{{ $n->slug }}" @selected($filters['bairro'] === $n->slug)>{{ $n->name }}</option>
                    @endforeach
                </select>
            @endif
            <label class="sr-only" for="f-tipo">Tipo de massagem</label>
            <select id="f-tipo" name="tipo" onchange="this.form.submit()">
                <option value="">Todos os tipos</option>
                @foreach ($types as $type)
                    <option value="{{ $type->slug }}" @selected($filters['tipo'] === $type->slug)>{{ $type->name }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="lx-btn lx-btn-ghost">Filtrar</button></noscript>
        </form>

        @if ($listings->isEmpty())
            <p class="lx-text" style="margin-top:56px">Nenhuma profissional encontrada com esses filtros.</p>
        @else
            <div class="lx-listings">
                @foreach ($listings as $listing)
                    <a href="{{ route('directory.show', $listing->slug) }}" class="lx-listing lx-reveal {{ $loop->index % 3 ? 'lx-d'.($loop->index % 3) : '' }}">
                        @if ($listing->coverUrl())
                            <img src="{{ $listing->coverUrl() }}" alt="" loading="lazy">
                        @else
                            <div class="ph" aria-hidden="true"></div>
                        @endif
                        <div class="body">
                            <span class="loc">{{ $listing->location() }}</span>
                            <h3>{{ $listing->title }}</h3>
                            @if ($listing->types->isNotEmpty())
                                <p class="tags">{{ $listing->types->pluck('name')->implode(' · ') }}</p>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>

            @if ($listings->hasPages())
                <nav class="lx-pager" aria-label="Páginas">
                    @if ($listings->onFirstPage())
                        <span>← Anteriores</span>
                    @else
                        <a href="{{ $listings->previousPageUrl() }}#anuncios">← Anteriores</a>
                    @endif
                    <span style="opacity:1;border:0;color:var(--muted)">{{ $listings->currentPage() }} de {{ $listings->lastPage() }}</span>
                    @if ($listings->hasMorePages())
                        <a href="{{ $listings->nextPageUrl() }}#anuncios">Próximas →</a>
                    @else
                        <span>Próximas →</span>
                    @endif
                </nav>
            @endif
        @endif
    </section>

    <footer class="lx-footer">
        <p class="seal">Conteúdo para maiores de 18 anos ✦ Discrição</p>
        <p>&copy; {{ now()->year }} {{ config('app.name') }}. Os anúncios são de responsabilidade de cada profissional.</p>
    </footer>
@endsection
