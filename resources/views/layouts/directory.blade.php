<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Diretório · '.config('app.name'))</title>
<meta name="description" content="@yield('description', 'Encontre profissionais de massagem perto de você e agende direto pelo site de cada uma.')">
@hasSection('canonical')<link rel="canonical" href="@yield('canonical')">@endif
@hasSection('og_image')<meta property="og:image" content="@yield('og_image')">@endif
<meta property="og:title" content="@yield('title', 'Diretório · '.config('app.name'))">
<meta name="robots" content="@yield('robots', 'index,follow')">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,700&family=Figtree:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('diretorio/diretorio.css') }}?v={{ filemtime(public_path('diretorio/diretorio.css')) }}">
</head>
<body>
<a class="skip" href="#conteudo">Pular para o conteúdo</a>

@php($platformUrl = (app()->isProduction() ? 'https' : request()->getScheme()).'://'.config('platform.hosts.platform').(request()->getPort() && ! in_array(request()->getPort(), [80, 443], true) ? ':'.request()->getPort() : ''))

<header class="topbar">
    <div class="wrap topbar__inner">
        <a class="logo" href="{{ route('directory.home') }}">Diretório</a>

        <form class="search" action="{{ route('directory.search') }}" method="GET" role="search">
            <label class="sr" for="busca">Buscar por cidade</label>
            <input id="busca" name="q" type="search" placeholder="Buscar por cidade" value="{{ request()->routeIs('directory.search') ? request('q') : '' }}" autocomplete="off">
        </form>

        <nav class="nav" aria-label="Principal">
            <a href="{{ $platformUrl }}/seja-profissional">Anunciar</a>
        </nav>

        <button class="menu-btn" aria-expanded="false" aria-controls="menu-mobile" aria-label="Abrir menu">
            <span></span><span></span><span></span>
        </button>
    </div>
    <div class="menu-mobile" id="menu-mobile" hidden>
        <form action="{{ route('directory.search') }}" method="GET" role="search" style="padding:.5rem 0">
            <label class="sr" for="busca-m">Buscar por cidade</label>
            <input id="busca-m" name="q" type="search" placeholder="Buscar por cidade" style="width:100%;padding:.6rem 1rem;border-radius:999px;border:0;font:inherit">
        </form>
        <a href="{{ route('directory.home') }}">Todas as cidades</a>
        <a href="{{ $platformUrl }}/seja-profissional">Anunciar</a>
    </div>
</header>

@yield('content')

<footer class="footer">
    <div class="wrap footer__inner">
        <div>
            <strong class="logo logo--light">Diretório</strong>
            <p>Conteúdo destinado a maiores de 18 anos. Os anúncios são de responsabilidade de cada profissional.</p>
        </div>
        <nav aria-label="Rodapé">
            <a href="{{ route('directory.home') }}">Todas as cidades</a>
            <a href="{{ $platformUrl }}/seja-profissional">Anunciar</a>
            @if (config('mail.from.address'))
                <a href="mailto:{{ config('mail.from.address') }}?subject={{ rawurlencode('Denúncia de anúncio') }}">Denunciar anúncio</a>
            @endif
        </nav>
        <small>© {{ now()->year }} {{ config('app.name') }}</small>
    </div>
</footer>

@stack('after')
<script src="{{ asset('diretorio/diretorio.js') }}?v={{ filemtime(public_path('diretorio/diretorio.js')) }}" defer></script>
</body>
</html>
