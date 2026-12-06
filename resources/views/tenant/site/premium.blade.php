@extends('layouts.luxe')

@use('App\Enums\Module')
@use('App\Support\Money')
@use('App\Support\Phone')

@php
    $scheduling = $tenant->hasModule(Module::Scheduling);
    $wa = Phone::whatsapp($tenant->whatsapp);
    $waUrl = $wa ? 'https://wa.me/'.$wa.'?text='.rawurlencode((string) $site['whatsapp_text']) : null;
    $exclusive = array_values(array_filter([
        $tenant->hasModule(Module::Vault) ? ['vault.index', __('Packs exclusivos'), __('Fotos e vídeos do meu universo particular, só para maiores de 18 anos.'), '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="3"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/><circle cx="12" cy="15.5" r="1.2"/></svg>'] : null,
        $tenant->hasModule(Module::Vip) ? ['shop.vip', __('Clube VIP'), __('Assinatura com acesso antecipado, condições especiais e conteúdo reservado.'), '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8l3.5 4L12 6l4.5 6L20 8l-1.5 10h-13L4 8z"/><path d="M6 21h12"/></svg>'] : null,
        $tenant->hasModule(Module::Streaming) ? ['video.index', __('Vídeo chamada'), __('Uma sala privada só nossa, onde você estiver, cobrada por minutos.'), '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6.5" width="13" height="11" rx="3"/><path d="M16 10.5l5-3v9l-5-3"/></svg>'] : null,
    ]));
    $roman = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII'];
    $fromPrice = $services->min('price_cents');
    $initials = \App\Support\Studio::initials($tenant->name);
    $vault = $exclusiveStats['vault'] ?? null;
    $vip = $exclusiveStats['vip'] ?? null;
    $video = $exclusiveStats['video'] ?? null;
    $n = 0;
    // Só entram as seções que têm o que mostrar.
    $sections = array_values(array_filter($sections, fn (string $key): bool => match ($key) {
        'services' => $services->isNotEmpty(),
        'packages' => $packages->isNotEmpty() || $waUrl !== null,
        'exclusive' => $exclusive !== [],
        'booking' => $scheduling,
        'gallery' => count($gallery) >= 3,
        default => true,
    }));
@endphp

@section('title', $site['seo_title'] ?: $tenant->name)
@section('i18n', 'on')

@push('head')
    <link rel="stylesheet" href="{{ asset('plataforma/premium.css') }}?v={{ filemtime(public_path('plataforma/premium.css')) }}">
@endpush
@push('body')
    <script src="{{ asset('plataforma/premium.js') }}?v={{ filemtime(public_path('plataforma/premium.js')) }}" defer></script>
@endpush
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
        <nav class="lx-nav" data-lx-nav aria-label="{{ __('Principal') }}">
            @if ($packages->isNotEmpty())
                <a href="#experiencias">{{ __('Experiências') }}</a>
            @elseif ($services->isNotEmpty())
                <a href="#servicos">{{ __('Serviços') }}</a>
            @endif
            @if ($tenant->hasModule(Module::Vault))
                <a href="{{ route('vault.index') }}">✦ {{ __('Exclusivo') }}</a>
            @endif
            @if ($scheduling)
                <a href="{{ route('booking.index') }}">{{ __('Agendar') }}</a>
            @endif
            <a href="{{ route('account.login') }}" class="lx-nav-cta">{{ __('Minha conta') }}</a>
        </nav>
        <x-lang-switch class="lx-lang" />
        <button type="button" class="lx-burger" data-lx-burger aria-label="{{ __('Abrir menu') }}">☰</button>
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
            <a href="#experiencias" class="lx-btn lx-btn-gold">✦ {{ __('Ver experiências') }}</a>
        @endif
        @if ($scheduling)
            <a href="{{ route('booking.index') }}" @class(['lx-btn', 'lx-btn-gold' => $packages->isEmpty(), 'lx-btn-ghost' => $packages->isNotEmpty()])>◎ {{ __('Agendar horário') }}</a>
        @endif
    </x-luxe.hero>

    <div class="px-facts" aria-label="{{ __('Destaques') }}">
        @if ($fromPrice !== null)
            <div><span>{{ __('A partir de') }}</span><b>{{ Money::brl((int) $fromPrice) }}</b></div>
        @endif
        @if ($services->isNotEmpty())
            <div><span>{{ __('Atendimentos') }}</span><b>{{ trans_choice('{1} :count opção|[2,*] :count opções', $services->count()) }}</b></div>
        @endif
        <div><span>{{ __('Atendimento') }}</span><b>{{ __('Só com hora marcada') }}</b></div>
        @if ($scheduling)
            <a href="{{ route('booking.index') }}" class="px-facts__cta">{{ __('Agendar agora') }} <span aria-hidden="true">→</span></a>
        @endif
    </div>

    <div class="lx-marquee" aria-hidden="true">
        <div class="lx-marquee-track">
            @foreach (range(1, 2) as $_)
                @foreach (['Conexão', 'Relaxamento', 'Prazer consciente', 'Sigilo', 'Elegância', 'Presença'] as $word)
                    <span>{{ __($word) }}</span><span class="dot">✦</span>
                @endforeach
            @endforeach
        </div>
    </div>

    @foreach ($sections as $section)
        @switch($section)
        @case('about')
        <section class="lx-section" id="sobre">
            <div class="lx-editorial">
                <div class="lx-frame px-arch lx-reveal" data-px-parallax>
                    <img src="{{ $site['about_image'] }}" alt="" loading="lazy">
                    <span class="px-seal" aria-hidden="true">{{ $initials }}</span>
                </div>
                <div class="lx-reveal lx-d1">
                    <span class="lx-kicker"><b>{{ $roman[$n++] }}</b> {{ __('Sobre') }}</span>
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
        @case('gallery')
        {{-- Galeria em carrossel 3D: as fotos do "Meu anúncio" dela. --}}
        <section class="lx-section px-gal" id="galeria" aria-labelledby="galeria-titulo" data-px-gal>
            <span class="lx-kicker lx-reveal"><b>{{ $roman[$n++] }}</b> {{ __('Galeria') }}</span>
            <h2 class="lx-title lx-reveal" id="galeria-titulo">{!! __('Cada detalhe, <em>do meu jeito</em>') !!}</h2>
            <div class="px-gal__stage" data-gal-stage>
                @foreach ($gallery as $photo)
                    <figure class="px-gal__item" data-gal-item>
                        <img src="{{ $photo }}" alt="{{ __('Foto :n de :nome', ['n' => $loop->iteration, 'nome' => $tenant->name]) }}" loading="{{ $loop->index < 3 ? 'eager' : 'lazy' }}" draggable="false">
                    </figure>
                @endforeach
                <span class="px-gal__glow" aria-hidden="true"></span>
            </div>
            <div class="px-gal__foot">
                <div class="px-gal__bar" aria-hidden="true"><span data-gal-fill></span></div>
                <div class="px-gal__nav">
                    <span class="px-gal__count" aria-live="polite"><b data-gal-i>01</b> / {{ str_pad((string) count($gallery), 2, '0', STR_PAD_LEFT) }}</span>
                    <button class="px-gal__arw" type="button" data-gal-prev aria-label="{{ __('Foto anterior') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
                    <button class="px-gal__arw" type="button" data-gal-next aria-label="{{ __('Próxima foto') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
                </div>
            </div>
        </section>
            @break
        @case('services')
            <section class="lx-section" id="servicos">
                <span class="lx-kicker lx-reveal"><b>{{ $roman[$n++] }}</b> {{ __('Atendimentos') }}</span>
                <h2 class="lx-title lx-reveal">{{ __('Meus serviços') }}</h2>
                <div class="px-svcs lx-reveal lx-d1">
                    @foreach ($services as $service)
                        @php($mins = (int) $service->duration_minutes)
                        @if ($scheduling)
                            <a class="px-svc" href="{{ route('booking.index', ['servico' => $service->id]) }}#passo-data">
                        @else
                            <div class="px-svc">
                        @endif
                            <span class="px-svc__n" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                            <span class="px-dial" style="--p: {{ min(100, (int) round($mins / 120 * 100)) }}" aria-hidden="true"><b>{{ $mins }}</b><small>min</small></span>
                            <span class="px-svc__body">
                                <h3>{{ $service->name }}</h3>
                                <small>{{ $service->is_video ? __('Por vídeo') : __('Presencial') }} · {{ Money::duration($mins) }}</small>
                            </span>
                            <span class="px-svc__price">{{ Money::brl($service->price_cents) }}</span>
                            @if ($scheduling)
                                <span class="px-svc__go" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
                            @endif
                        @if ($scheduling)
                            </a>
                        @else
                            </div>
                        @endif
                    @endforeach
                </div>
                @if ($scheduling)
                    <p class="lx-reveal lx-d2" style="margin-top:48px"><a href="{{ route('booking.index') }}" class="lx-btn lx-btn-ghost">{{ __('Escolher horário') }}</a></p>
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
                <span class="lx-kicker lx-reveal"><b>{{ $roman[$n++] }}</b> {{ __('Pacotes') }}</span>
                <h2 class="lx-title lx-reveal">{{ __('Menu de Experiências') }}</h2>

                <div class="px-packs">
                    @foreach ($packages as $package)
                        @php($featured = $packages->count() > 1 && $loop->index === 1)
                        @php($credits = max(1, (int) $package->credits))
                        <article @class(['px-pack', 'lx-reveal', 'is-featured' => $featured, 'lx-d'.min($loop->index, 3) => $loop->index > 0])>
                            @if ($featured)<span class="px-pack__ribbon">{{ __('Recomendado') }}</span>@endif
                            <div class="px-pack__top">
                                <span class="px-pack__hours"><b>{{ $credits }}</b>{{ trans_choice('{1} hora|[2,*] horas', $credits) }}</span>
                                <span class="px-beads" aria-hidden="true">@for ($i = 0; $i < min($credits, 8); $i++)<i></i>@endfor</span>
                            </div>
                            <h3>{{ $package->name }}</h3>
                            <p class="px-pack__desc">{{ $package->description ?: ($credits === 1 ? __('Ideal para uma sessão profunda de relaxamento e prazer consciente.') : __('Ideal para uma jornada completa de relaxamento e prazer consciente.')) }}</p>
                            <div class="px-pack__price">
                                <b>{{ Money::brl($package->price_cents) }}</b>
                                @if ($credits > 1)<span>{{ __(':valor por hora', ['valor' => Money::brl((int) round($package->price_cents / $credits))]) }}</span>@endif
                            </div>
                            <ul class="px-pack__facts">
                                <li>{{ $package->validity_days ? __('Válido por :dias dias', ['dias' => $package->validity_days]) : __('Sem prazo de validade') }}</li>
                                <li>{{ __('Agende quando quiser, direto no site') }}</li>
                            </ul>
                            <a href="{{ route('shop.packages') }}" @class(['lx-btn', 'lx-btn-gold' => $featured, 'lx-btn-ghost' => ! $featured])>{{ __('Comprar créditos') }}</a>
                        </article>
                    @endforeach

                    @if ($waUrl)
                        <article class="px-pack is-custom lx-reveal lx-d2">
                            <div class="px-pack__top">
                                <span class="px-pack__hours"><b>∞</b>{{ __('sob medida') }}</span>
                            </div>
                            <h3>{{ __('Experiência Personalizada') }}</h3>
                            <p class="px-pack__desc">{{ __('Deseja algo único? Converse comigo para criarmos uma experiência com duração e técnicas sob medida para os seus desejos.') }}</p>
                            <div class="px-pack__price"><b>{{ __('Sob consulta') }}</b></div>
                            <ul class="px-pack__facts">
                                <li>{{ __('Duração flexível') }}</li>
                                <li>{{ __('Combinado pelo WhatsApp') }}</li>
                            </ul>
                            <a href="{{ $waUrl }}" target="_blank" rel="noopener" class="lx-btn lx-btn-wa">{{ __('Falar no WhatsApp') }}</a>
                        </article>
                    @endif
                </div>
            </section>
            @break
        @case('exclusive')
            <section class="lx-section" id="exclusivo">
                <span class="lx-kicker lx-reveal"><b>{{ $roman[$n++] }}</b> {{ __('Reservado') }}</span>
                <h2 class="lx-title lx-reveal">{{ __('Universo Exclusivo') }}</h2>
                <div class="px-fan px-fan--{{ count($exclusive) }}">
                    @foreach ($exclusive as [$route, $title, $text, $icon])
                        <a href="{{ route($route) }}" class="px-cardf" data-n="{{ $roman[$loop->index] }}">
                            <span class="px-cardf__in">
                                @if ($route === 'vault.index')
                                        <span class="px-viz px-viz--pk" aria-hidden="true">
                                            <span class="px-viz__tiles"><i></i><i></i><i></i><i></i><i></i><i></i></span>
                                            <span class="px-viz__lock">{!! $icon !!}</span>
                                            <span class="px-viz__foot">
                                                <span>{{ trans_choice('{1} :count pack|[0,*] :count packs', $vault['count'] ?? 0) }}</span>
                                                @if (! empty($vault['from']))<b>{{ __('a partir de :valor', ['valor' => Money::brl((int) $vault['from'])]) }}</b>@endif
                                            </span>
                                        </span>
                                @elseif ($route === 'shop.vip')
                                        <span class="px-viz px-viz--vip" aria-hidden="true">
                                            <span class="px-vipcard">
                                                <span class="px-vipcard__row"><b>VIP</b><i></i></span>
                                                <span class="px-vipcard__row"><span>{{ $tenant->name }}<br>{{ __('Membro VIP') }}</span><span>{{ $initials }}</span></span>
                                            </span>
                                            @if ($vip)
                                                <span class="px-viz__tag">{{ Money::brl($vip->price_cents) }}{{ $vip->period_days === 30 ? __('/mês') : ' '.__('a cada :dias dias', ['dias' => $vip->period_days]) }}</span>
                                            @endif
                                        </span>
                                @else
                                        <span class="px-viz px-viz--vd" aria-hidden="true">
                                            <span class="px-call">
                                                <span class="px-call__live"><i></i> {{ __('Sala privada') }}</span>
                                                <span class="px-call__av">{{ $initials }}</span>
                                                <span class="px-call__me"></span>
                                            </span>
                                            <span class="px-call__bar"><i></i><i></i><i class="end"></i></span>
                                            @if ($video)
                                                <span class="px-viz__tag">{{ __(':min min por :valor', ['min' => $video->minutes, 'valor' => Money::brl($video->price_cents)]) }}</span>
                                            @endif
                                        </span>
                                @endif
                                <h3>{{ $title }}</h3>
                                <p>{{ $text }}</p>
                                <span class="px-cardf__go">{{ __('Acessar') }} <span aria-hidden="true">→</span></span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </section>
            @break
        @case('booking')
            <section class="lx-section lx-final px-final" id="agendar">
                <span class="lx-kicker lx-reveal"><b>✦</b> {{ __('Agendamento') }}</span>
                <h2 class="lx-title lx-reveal">{{ __('Reserve o seu momento') }}</h2>
                <div class="lx-panel lx-reveal lx-d1">
                    <p class="lx-text" style="margin-bottom:30px">{{ __('Escolha o horário e confirme em poucos passos. Já tem um pacote? Entre na sua conta e use os seus créditos.') }}</p>
                    <div class="lx-actions">
                        <a href="{{ route('booking.index') }}" class="lx-btn lx-btn-gold">◎ {{ __('Agendar horário') }}</a>
                        <a href="{{ route('account.login') }}" class="lx-btn lx-btn-ghost">{{ __('Usar meus créditos') }}</a>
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
        <p class="seal">{{ __('Atendimento exclusivo para maiores de 18 anos') }} ✦ {{ __('Sigilo absoluto') }}</p>
        <p>&copy; {{ now()->year }} {{ $tenant->name }}. {{ __('Todos os direitos reservados.') }}</p>
        <p style="margin-top:12px">
            <a href="{{ route('account.login') }}">{{ __('Minha conta') }}</a> &nbsp;•&nbsp;
            <a href="{{ route('login') }}">{{ __('Área da profissional') }}</a>
        </p>
    </footer>

    @if ($scheduling)
        <div class="lx-float">
            <a href="{{ route('booking.index') }}" class="lx-btn lx-btn-gold">◎ {{ __('Agendar') }}</a>
        </div>
    @endif
    @if (in_array('gallery', $sections, true))
        <div class="px-lb" data-gal-lb role="dialog" aria-modal="true" aria-label="{{ __('Galeria em tela cheia') }}" hidden>
            <img alt="" data-gal-lb-img>
            <button class="px-gal__arw px-lb__prev" type="button" data-gal-lb-prev aria-label="{{ __('Foto anterior') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
            <button class="px-gal__arw px-lb__next" type="button" data-gal-lb-next aria-label="{{ __('Próxima foto') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
            <button class="px-gal__arw px-lb__x" type="button" data-gal-lb-x aria-label="{{ __('Fechar') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
            <p class="px-lb__count">{!! __(':atual de :total', ['atual' => '<b data-gal-lb-i>1</b>', 'total' => count($gallery)]) !!}</p>
        </div>
    @endif
@endsection
