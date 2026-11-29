@extends('layouts.luxe')

@section('title', $listing->title.' · '.($listing->city?->label() ?? 'Diretório'))
@section('description', \Illuminate\Support\Str::limit((string) $listing->description, 160))
@if ($listing->coverUrl())
    @section('og_image', $listing->coverUrl())
@endif

@section('content')
    <header class="lx-header" data-lx-header>
        <a href="{{ route('directory.home') }}" class="lx-brand"><span>Diretório</span></a>
        <nav class="lx-nav" data-lx-nav aria-label="Principal">
            <a href="{{ route('directory.home') }}">← Todas as profissionais</a>
            <a href="{{ route('directory.book', $listing->slug) }}" class="lx-nav-cta">Agendar</a>
        </nav>
        <button type="button" class="lx-burger" data-lx-burger aria-label="Abrir menu">☰</button>
    </header>

    <section class="lx-section" style="padding-top:150px">
        <div class="lx-editorial">
            <div class="lx-frame lx-reveal">
                @if ($listing->coverUrl())
                    <img src="{{ $listing->coverUrl() }}" alt="{{ $listing->title }}">
                @else
                    <div style="aspect-ratio:4/5;background:linear-gradient(135deg,#1a1411,#0b0908);border-radius:4px;position:relative;z-index:1"></div>
                @endif
            </div>
            <div class="lx-reveal lx-d1">
                <span class="lx-kicker"><b>✦</b> {{ $listing->location() }}</span>
                <h1 class="lx-title" style="font-size:clamp(2.2rem,4.5vw,3.2rem)">{{ $listing->title }}</h1>
                @if ($listing->types->isNotEmpty())
                    <div class="lx-tags">
                        @foreach ($listing->types as $type)
                            <span>{{ $type->name }}</span>
                        @endforeach
                    </div>
                @endif
                @if ($listing->description)
                    <div class="lx-text" style="margin:28px 0 0">
                        @foreach (preg_split('/\n\s*\n/', trim($listing->description)) ?: [] as $paragraph)
                            <p>{{ $paragraph }}</p>
                        @endforeach
                    </div>
                @endif
                <div class="lx-actions" style="justify-content:flex-start;margin-top:36px">
                    <a href="{{ route('directory.book', $listing->slug) }}" class="lx-btn lx-btn-gold">◎ Agendar horário</a>
                    <a href="{{ $listing->tenant->url('/') }}" class="lx-btn lx-btn-ghost">Ver site</a>
                </div>
            </div>
        </div>

        @if ($listing->photoUrls())
            <div class="lx-gallery">
                @foreach ($listing->photoUrls() as $url)
                    <img src="{{ $url }}" alt="" loading="lazy" class="lx-reveal">
                @endforeach
            </div>
        @endif
    </section>

    <footer class="lx-footer">
        <p class="seal">Conteúdo para maiores de 18 anos ✦ Discrição</p>
        <p><a href="{{ route('directory.home') }}">Voltar ao diretório</a></p>
    </footer>

    <div class="lx-float">
        <a href="{{ route('directory.book', $listing->slug) }}" class="lx-btn lx-btn-gold">◎ Agendar</a>
    </div>
@endsection
