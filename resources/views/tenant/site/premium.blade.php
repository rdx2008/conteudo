@extends('layouts.luxe')

@use('App\Enums\Module')
@use('App\Support\Money')
@use('App\Support\Phone')

@php
    $scheduling = $tenant->hasModule(Module::Scheduling);
    $wa = Phone::whatsapp($tenant->whatsapp);
    $waUrl = $wa ? 'https://wa.me/'.$wa.'?text='.rawurlencode((string) $site['whatsapp_text']) : null;
    $exclusive = array_values(array_filter([
        $tenant->hasModule(Module::Vault) ? ['vault.index', 'Packs exclusivos', 'Fotos e vídeos do meu universo particular, só para maiores de 18 anos.', '✦'] : null,
        $tenant->hasModule(Module::Vip) ? ['shop.vip', 'Clube VIP', 'Assinatura com acesso antecipado, condições especiais e conteúdo reservado.', '♛'] : null,
        $tenant->hasModule(Module::Streaming) ? ['video.index', 'Vídeo chamada', 'Uma sala privada só nossa, onde você estiver, cobrada por minutos.', '◎'] : null,
    ]));
    $roman = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII'];
    $n = 0;
    // Só entram as seções que têm o que mostrar.
    $sections = array_values(array_filter($sections, fn (string $key): bool => match ($key) {
        'services' => $services->isNotEmpty(),
        'packages' => $packages->isNotEmpty() || $waUrl !== null,
        'exclusive' => $exclusive !== [],
        'booking' => $scheduling,
        default => true,
    }));
@endphp

@section('title', $site['seo_title'] ?: $tenant->name)
@section('description', (string) ($site['seo_description'] ?: $site['hero_text']))
@section('og_image', url((string) $site['hero_image']))

@section('content')
    <header class="lx-header" data-lx-header>
        <a href="{{ route('tenant.site') }}" class="lx-brand">
            @if ($site['logo'])
                <img src="{{ $site['logo'] }}" alt="{{ $tenant->name }}">
            @else
                <span>{{ $tenant->name }}</span>
            @endif
        </a>
        <nav class="lx-nav" data-lx-nav aria-label="Principal">
            @if ($packages->isNotEmpty())
                <a href="#experiencias">Experiências</a>
            @elseif ($services->isNotEmpty())
                <a href="#servicos">Serviços</a>
            @endif
            @if ($tenant->hasModule(Module::Vault))
                <a href="{{ route('vault.index') }}">✦ Exclusivo</a>
            @endif
            @if ($scheduling)
                <a href="{{ route('booking.index') }}">Agendar</a>
            @endif
            <a href="{{ route('account.login') }}" class="lx-nav-cta">Minha conta</a>
        </nav>
        <button type="button" class="lx-burger" data-lx-burger aria-label="Abrir menu">☰</button>
    </header>

    <x-luxe.hero
        :video="$site['hero_video']"
        :image="$site['hero_image']"
        :eyebrow="$site['hero_eyebrow']"
        :title="$site['hero_title']"
        :highlight="$site['hero_highlight']"
        :lead="$site['hero_text']"
        next="sobre"
    >
        @if ($packages->isNotEmpty())
            <a href="#experiencias" class="lx-btn lx-btn-gold">✦ Ver experiências</a>
        @endif
        @if ($scheduling)
            <a href="{{ route('booking.index') }}" @class(['lx-btn', 'lx-btn-gold' => $packages->isEmpty(), 'lx-btn-ghost' => $packages->isNotEmpty()])>◎ Agendar horário</a>
        @endif
    </x-luxe.hero>

    <div class="lx-marquee" aria-hidden="true">
        <div class="lx-marquee-track">
            @foreach (range(1, 2) as $_)
                @foreach (['Conexão', 'Relaxamento', 'Prazer consciente', 'Sigilo', 'Elegância', 'Presença'] as $word)
                    <span>{{ $word }}</span><span class="dot">✦</span>
                @endforeach
            @endforeach
        </div>
    </div>

    @foreach ($sections as $section)
        @switch($section)
        @case('about')
        <section class="lx-section" id="sobre">
            <div class="lx-editorial">
                <div class="lx-frame lx-reveal">
                    <img src="{{ $site['about_image'] }}" alt="" loading="lazy">
                </div>
                <div class="lx-reveal lx-d1">
                    <span class="lx-kicker"><b>{{ $roman[$n++] }}</b> Sobre</span>
                    <h2 class="lx-title">{{ $site['about_title'] }}</h2>
                    <div class="lx-text" style="margin:0">
                        @foreach (preg_split('/\n\s*\n/', trim((string) $site['about_text'])) ?: [] as $paragraph)
                            <p>{{ $paragraph }}</p>
                        @endforeach
                    </div>
                    <p class="lx-sign">{{ $tenant->name }}</p>
                </div>
            </div>
        </section>
            @break
        @case('services')
            <section class="lx-section" id="servicos">
                <span class="lx-kicker lx-reveal"><b>{{ $roman[$n++] }}</b> Atendimentos</span>
                <h2 class="lx-title lx-reveal">Carta de Serviços</h2>
                <div class="lx-menu lx-reveal lx-d1">
                    @foreach ($services as $service)
                        <div class="lx-menu-item">
                            <div>
                                <h3>{{ $service->name }}</h3>
                                <small>{{ Money::duration($service->duration_minutes) }}{{ $service->is_video ? ' · por vídeo' : '' }}</small>
                            </div>
                            <span class="dots" aria-hidden="true"></span>
                            <span class="price">{{ Money::brl($service->price_cents) }}</span>
                        </div>
                    @endforeach
                </div>
                @if ($scheduling)
                    <p class="lx-reveal lx-d2" style="margin-top:48px"><a href="{{ route('booking.index') }}" class="lx-btn lx-btn-ghost">Escolher horário</a></p>
                @endif
            </section>
            @break
        @case('quote')
        <section class="lx-quote" style="--quote-img: url('{{ $site['quote_image'] }}')">
            <blockquote class="lx-reveal">{{ $site['quote'] }}</blockquote>
            <cite class="lx-reveal lx-d1">{{ $tenant->name }}</cite>
        </section>
            @break
        @case('packages')
            <section class="lx-section" id="experiencias">
                <span class="lx-kicker lx-reveal"><b>{{ $roman[$n++] }}</b> Pacotes</span>
                <h2 class="lx-title lx-reveal">Menu de Experiências</h2>

                <div class="lx-cards">
                    @foreach ($packages as $package)
                        @php($featured = $packages->count() > 1 && $loop->index === 1)
                        <article @class(['lx-card', 'lx-reveal', 'is-featured' => $featured, 'lx-d'.min($loop->index, 3) => $loop->index > 0])>
                            <h3>{{ $package->name }}</h3>
                            <div class="meta">
                                <span><strong>{{ $package->credits }}</strong> {{ $package->credits === 1 ? 'hora' : 'horas' }}</span>
                                @if ($package->validity_days)
                                    <span>•</span><span>vale {{ $package->validity_days }} dias</span>
                                @endif
                            </div>
                            <div class="price">{{ Money::brl($package->price_cents) }}@if ($package->credits > 1)<small>/pacote</small>@endif</div>
                            <p>{{ $package->description ?: ($package->credits === 1 ? 'Ideal para uma sessão profunda de relaxamento e prazer consciente.' : 'Ideal para uma jornada completa de relaxamento e prazer consciente.') }}</p>
                            <a href="{{ route('shop.packages') }}" @class(['lx-btn', 'lx-btn-gold' => $featured, 'lx-btn-ghost' => ! $featured])>Comprar créditos</a>
                        </article>
                    @endforeach

                    @if ($waUrl)
                        <article class="lx-card is-custom lx-reveal lx-d2">
                            <h3>Experiência Personalizada</h3>
                            <div class="meta"><span>Duração flexível</span><span>•</span><span>Sob medida</span></div>
                            <div class="price">Sob consulta</div>
                            <p>Deseja algo único? Converse comigo para criarmos uma experiência com duração e técnicas sob medida para os seus desejos.</p>
                            <a href="{{ $waUrl }}" target="_blank" rel="noopener" class="lx-btn lx-btn-wa">Falar no WhatsApp</a>
                        </article>
                    @endif
                </div>
            </section>
            @break
        @case('exclusive')
            <section class="lx-section" id="exclusivo">
                <span class="lx-kicker lx-reveal"><b>{{ $roman[$n++] }}</b> Reservado</span>
                <h2 class="lx-title lx-reveal">Universo Exclusivo</h2>
                <div class="lx-cards">
                    @foreach ($exclusive as [$route, $title, $text, $icon])
                        <article class="lx-card lx-reveal {{ $loop->index ? 'lx-d'.min($loop->index, 3) : '' }}">
                            <span class="lx-ico" aria-hidden="true">{{ $icon }}</span>
                            <h3>{{ $title }}</h3>
                            <p>{{ $text }}</p>
                            <a href="{{ route($route) }}" class="lx-btn lx-btn-ghost">Acessar</a>
                        </article>
                    @endforeach
                </div>
            </section>
            @break
        @case('booking')
            <section class="lx-section lx-final" id="agendar">
                <span class="lx-kicker lx-reveal"><b>✦</b> Agendamento</span>
                <h2 class="lx-title lx-reveal">Reserve o seu momento</h2>
                <div class="lx-panel lx-reveal lx-d1">
                    <p class="lx-text" style="margin-bottom:30px">Escolha o horário e confirme em poucos passos. Já tem um pacote? Entre na sua conta e use os seus créditos.</p>
                    <div class="lx-actions">
                        <a href="{{ route('booking.index') }}" class="lx-btn lx-btn-gold">◎ Agendar horário</a>
                        <a href="{{ route('account.login') }}" class="lx-btn lx-btn-ghost">Usar meus créditos</a>
                    </div>
                </div>
            </section>
            @break
        @endswitch
    @endforeach

    <footer class="lx-footer">
        @if ($site['logo'])
            <img src="{{ $site['logo'] }}" alt="">
        @endif
        <p class="seal">Atendimento exclusivo para maiores de 18 anos ✦ Sigilo absoluto</p>
        <p>&copy; {{ now()->year }} {{ $tenant->name }}. Todos os direitos reservados.</p>
        <p style="margin-top:12px">
            <a href="{{ route('account.login') }}">Minha conta</a> &nbsp;•&nbsp;
            <a href="{{ route('login') }}">Área da profissional</a>
        </p>
    </footer>

    @if ($scheduling)
        <div class="lx-float">
            <a href="{{ route('booking.index') }}" class="lx-btn lx-btn-gold">◎ Agendar</a>
        </div>
    @endif
@endsection
