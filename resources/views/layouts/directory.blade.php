<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'en' ? 'en' : 'pt-BR' }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', __('Anúncios').' · '.config('app.name'))</title>
<meta name="description" content="@yield('description', __('Encontre profissionais de massagem perto de você e agende direto pelo site de cada uma.'))">
@hasSection('canonical')<link rel="canonical" href="@yield('canonical')">@endif
@hasSection('og_image')<meta property="og:image" content="@yield('og_image')">@else<meta property="og:image" content="{{ asset('plataforma/og-anuncios.jpg') }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">@endif
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ config('app.name') }}">
<meta property="og:locale" content="{{ app()->getLocale() === 'en' ? 'en_US' : 'pt_BR' }}">
<x-lang-alternates />
<meta name="twitter:card" content="summary_large_image">
<meta property="og:title" content="@yield('title', __('Anúncios').' · '.config('app.name'))">
<meta name="theme-color" content="#0a0a0a">
<script>(function(){try{var t=localStorage.getItem("diretorio_tema");if(t==="light"){document.documentElement.setAttribute("data-theme","light");document.querySelector('meta[name="theme-color"]').setAttribute("content","#ffffff");}}catch(e){}})();</script>
<meta name="robots" content="@yield('robots', 'index,follow')">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500;1,600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('diretorio/diretorio.css') }}?v={{ filemtime(public_path('diretorio/diretorio.css')) }}">
@stack('head')
</head>
<body>
@isset($ageGate)
    @include('age.popup', $ageGate)
@endisset
<a class="skip" href="#conteudo">{{ __('Pular para o conteúdo') }}</a>

{{-- Na home a busca fica no destaque da página: o topo não repete. --}}
@php($isHome = request()->routeIs('directory.home'))
@php($platformUrl = (app()->isProduction() ? 'https' : request()->getScheme()).'://'.config('platform.hosts.platform').(request()->getPort() && ! in_array(request()->getPort(), [80, 443], true) ? ':'.request()->getPort() : ''))

<header class="topbar">
    <div class="wrap topbar__inner">
        <a class="logo-lux" href="{{ route('directory.home') }}" aria-label="{{ __('Anúncios') }} {{ config('app.name') }}"><img src="{{ asset('plataforma/logo.png') }}" alt="" width="360" height="113"><span>{{ __('Anúncios') }}</span></a>

        @unless ($isHome)
            <form class="search city-suggest" action="{{ route('directory.search') }}" method="GET" role="search">
                <label class="sr" for="busca">{{ __('Buscar por cidade') }}</label>
                <input id="busca" name="q" type="search" placeholder="{{ __('Buscar por cidade') }}" autocomplete="off" data-city-suggest>
            </form>
        @endunless

        <nav class="nav" aria-label="{{ __('Principal') }}">
            <a class="nav__map" href="{{ route('directory.map') }}">{{ __('Perto de mim') }}</a>
            <a class="nav__cta" href="{{ $platformUrl }}/seja-profissional">{{ __('Anunciar') }}</a>
        </nav>

        <x-lang-switch class="topbar__lang" />

        <button class="theme-toggle" type="button" data-theme-toggle aria-label="{{ __('Alternar entre tema claro e escuro') }}" title="{{ __('Tema claro/escuro') }}">
            <svg class="i-moon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5z" fill="currentColor"/></svg>
            <svg class="i-sun" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="12" cy="12" r="4.2" fill="currentColor"/><path d="M12 2.5v2.4M12 19.1v2.4M2.5 12h2.4M19.1 12h2.4M5.3 5.3L7 7M17 17l1.7 1.7M5.3 18.7L7 17M17 7l1.7-1.7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        </button>

        <button class="menu-btn" aria-expanded="false" aria-controls="menu-mobile" aria-label="{{ __('Abrir menu') }}">
            <span></span><span></span><span></span>
        </button>
    </div>
    <div class="menu-mobile" id="menu-mobile" hidden>
        @unless ($isHome)
            <form class="city-suggest" action="{{ route('directory.search') }}" method="GET" role="search" style="padding:.5rem 0">
                <label class="sr" for="busca-m">{{ __('Buscar por cidade') }}</label>
                <input id="busca-m" name="q" type="search" placeholder="{{ __('Buscar por cidade') }}" autocomplete="off" data-city-suggest style="width:100%;padding:.6rem 1rem;border-radius:999px;border:0;font:inherit">
            </form>
        @endunless
        <a href="{{ route('directory.home') }}">{{ __('Todas as cidades') }}</a>
        <a href="{{ route('directory.map') }}">{{ __('Perto de mim') }}</a>
        <a href="{{ $platformUrl }}/seja-profissional">{{ __('Anunciar') }}</a>
        <x-lang-switch class="menu-mobile__lang" />
    </div>
</header>

@yield('content')

<footer class="footer footer--lux">
    <div class="wrap footer__inner">
        <div>
            <a class="logo-lux" href="{{ route('directory.home') }}" aria-label="{{ __('Anúncios') }} {{ config('app.name') }}"><img src="{{ asset('plataforma/logo.png') }}" alt="" width="360" height="113" loading="lazy"><span>{{ __('Anúncios') }}</span></a>
            <p>{{ __('Conteúdo destinado a maiores de 18 anos. Os anúncios são de responsabilidade de cada profissional.') }}</p>
        </div>
        <nav aria-label="{{ __('Rodapé') }}">
            <a href="{{ route('directory.home') }}">{{ __('Todas as cidades') }}</a>
            <a href="{{ $platformUrl }}/seja-profissional">{{ __('Anunciar') }}</a>
            @if (config('mail.from.address'))
                <a href="mailto:{{ config('mail.from.address') }}?subject={{ rawurlencode(__('Denúncia de anúncio')) }}">{{ __('Denunciar anúncio') }}</a>
            @endif
        </nav>
        <small>© {{ now()->year }} {{ config('app.name') }}</small>
    </div>
</footer>

@if (app()->getLocale() === 'en')
<script>window.I18N = @json(\App\Support\JsStrings::map(\App\Support\JsStrings::DIRECTORY));</script>
@endif
@stack('after')
<script src="{{ asset('diretorio/diretorio.js') }}?v={{ filemtime(public_path('diretorio/diretorio.js')) }}" defer></script>
</body>
</html>
