{{-- Páginas de erro no visual LUX. Descobre onde o erro aconteceu (plataforma,
     anúncios ou site da profissional) só pelo host e pelo tenant já resolvido.
     Tudo em try/catch e com CSS embutido: um erro 500 com banco fora do ar
     ainda precisa desta página funcionando. --}}
@php
    $errHost = request()->getHost();
    $errScheme = request()->getScheme().'://';
    $errHosts = (array) config('platform.hosts', []);
    $errTenant = null;
    $errAccent = '#c9a227';
    try {
        $errCurrent = app(\App\Support\Tenancy\CurrentTenant::class);
        $errTenant = $errCurrent->get();
        // Rota inexistente no site dela: o 404 sai antes do middleware que
        // identifica o tenant, então resolve pelo host aqui.
        if ($errTenant === null && ! in_array($errHost, $errHosts, true)) {
            $errTenant = app(\App\Support\Tenancy\TenantResolver::class)->resolve($errHost);
            $errCurrent->set($errTenant);
        }
        if ($errTenant !== null) {
            $errAccent = \App\Support\Studio::accent();
        }
    } catch (\Throwable) {
        $errTenant = null;
    }

    if ($errTenant !== null) {
        $errPlace = 'tenant';
        $errBrand = $errTenant->name;
        $errHome = $errScheme.$errHost.'/';
        $errHomeLabel = 'Voltar ao site';
    } elseif ($errHost === ($errHosts['directory'] ?? null)) {
        $errPlace = 'directory';
        $errBrand = 'Anúncios';
        $errHome = $errScheme.$errHost.'/';
        $errHomeLabel = 'Ver os anúncios';
    } else {
        $errPlace = 'platform';
        $errBrand = config('app.name');
        $errHome = $errScheme.($errHosts['platform'] ?? $errHost).'/';
        $errHomeLabel = 'Ir para o início';
    }

    $errInk = '#0d0d0d';
    try {
        $errInk = \App\Support\Studio::accentInk($errAccent);
    } catch (\Throwable) {
    }
    $errInitials = $errTenant !== null ? \App\Support\Studio::initials($errTenant->name) : '';
    $errLogo = $errPlace !== 'tenant' && file_exists(public_path('plataforma/logo.png'));
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#0d0d0d">
<title>@yield('title') · {{ $errBrand }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Playfair+Display:ital,wght@0,600;1,500&display=swap" rel="stylesheet">
<style>
:root { --a: {{ $errAccent }}; --a-ink: {{ $errInk }}; --serif: "Playfair Display", Georgia, serif; --sans: "Inter", system-ui, -apple-system, "Segoe UI", sans-serif; }
*, *::before, *::after { box-sizing: border-box; }
html, body { height: 100%; }
body { margin: 0; font: 400 16px/1.6 var(--sans); color: #f4efe6; background: #0b0a0a; display: flex; flex-direction: column; overflow-x: hidden; }
a { color: inherit; text-decoration: none; }
:focus-visible { outline: 3px solid var(--a); outline-offset: 3px; border-radius: 8px; }
.e-sky { position: fixed; inset: 0; pointer-events: none; overflow: hidden; z-index: 0; }
.e-sky::before { content: ""; position: absolute; inset: -20%; background:
    radial-gradient(40% 35% at 22% 18%, color-mix(in srgb, var(--a) 22%, transparent), transparent 70%),
    radial-gradient(45% 40% at 85% 90%, rgba(107, 15, 26, .45), transparent 70%); }
.e-ring { position: absolute; left: 50%; top: 46%; width: min(92vmin, 760px); aspect-ratio: 1; translate: -50% -50%; border-radius: 50%;
    border: 1px solid color-mix(in srgb, var(--a) 28%, transparent); }
.e-ring::before, .e-ring::after { content: ""; position: absolute; inset: 9%; border-radius: 50%; border: 1px dashed color-mix(in srgb, var(--a) 18%, transparent); animation: e-spin 90s linear infinite; }
.e-ring::after { inset: 21%; border-style: solid; border-color: transparent; border-top-color: color-mix(in srgb, var(--a) 55%, transparent); animation-duration: 14s; }
.e-dot { position: absolute; top: -5px; left: 50%; width: 10px; height: 10px; margin-left: -5px; border-radius: 50%; background: var(--a); box-shadow: 0 0 18px var(--a); }
.e-ring__spin { position: absolute; inset: 0; animation: e-spin 40s linear infinite; }
@keyframes e-spin { to { rotate: 360deg; } }
@media (prefers-reduced-motion: reduce) { .e-ring::before, .e-ring::after, .e-ring__spin { animation: none; } }
.e-top { position: relative; z-index: 1; display: flex; justify-content: center; padding: 28px 20px 0; }
.e-brand { display: inline-flex; align-items: center; gap: 12px; font: 600 1.05rem/1 var(--serif); letter-spacing: .01em; }
.e-brand img { height: 40px; width: auto; }
.e-seal { display: grid; place-items: center; width: 42px; height: 42px; border-radius: 50%; border: 1px solid var(--a); color: var(--a); font: 500 .95rem/1 var(--serif); font-style: italic; }
.e-main { position: relative; z-index: 1; flex: 1; display: grid; place-items: center; padding: 32px 20px 48px; text-align: center; }
.e-box { max-width: 560px; }
.e-code { font: italic 500 clamp(6rem, 24vw, 11rem)/.9 var(--serif); letter-spacing: -.02em; color: transparent;
    -webkit-text-stroke: 1.5px var(--a); background: linear-gradient(180deg, color-mix(in srgb, var(--a) 40%, transparent), transparent 75%); -webkit-background-clip: text; background-clip: text; }
.e-kicker { margin: 18px 0 0; font: 600 .74rem/1 var(--sans); letter-spacing: .28em; text-transform: uppercase; color: var(--a); }
.e-title { margin: 14px 0 0; font: 600 clamp(1.7rem, 5vw, 2.4rem)/1.15 var(--serif); }
.e-text { margin: 14px auto 0; max-width: 44ch; color: rgba(244, 239, 230, .72); }
.e-actions { display: flex; flex-wrap: wrap; gap: 12px; justify-content: center; margin-top: 30px; }
.e-btn { display: inline-flex; align-items: center; gap: 8px; min-height: 48px; padding: 0 24px; border-radius: 999px; font: 600 .95rem/1 var(--sans); cursor: pointer; border: 1px solid transparent; transition: transform .2s, background .2s, border-color .2s; }
.e-btn:hover { transform: translateY(-2px); }
.e-btn--gold { background: var(--a); color: var(--a-ink); box-shadow: 0 10px 30px -10px var(--a); }
.e-btn--ghost { background: transparent; color: #f4efe6; border-color: rgba(244, 239, 230, .22); font-family: var(--sans); }
.e-btn--ghost:hover { border-color: var(--a); }
.e-foot { position: relative; z-index: 1; padding: 0 20px 24px; text-align: center; font-size: .8rem; color: rgba(244, 239, 230, .42); }
</style>
</head>
<body>
<div class="e-sky" aria-hidden="true">
    <div class="e-ring"><div class="e-ring__spin"><span class="e-dot"></span></div></div>
</div>

<header class="e-top">
    <a class="e-brand" href="{{ $errHome }}" aria-label="{{ $errBrand }}">
        @if ($errLogo)
            <img src="{{ asset('plataforma/logo.png') }}" alt="{{ config('app.name') }}" width="128" height="40">
            @if ($errPlace === 'directory')<span>Anúncios</span>@endif
        @elseif ($errPlace === 'tenant')
            <span class="e-seal" aria-hidden="true">{{ $errInitials }}</span><span>{{ $errBrand }}</span>
        @else
            <span>{{ $errBrand }}</span>
        @endif
    </a>
</header>

<main class="e-main">
    <div class="e-box">
        <div class="e-code" aria-hidden="true">@yield('code')</div>
        <p class="e-kicker">Erro @yield('code')</p>
        <h1 class="e-title">@yield('heading')</h1>
        <p class="e-text">@yield('message')</p>
        <div class="e-actions">
            @hasSection('action')
                @yield('action')
            @else
                <a class="e-btn e-btn--gold" href="{{ $errHome }}">{{ $errHomeLabel }}</a>
            @endif
            <button class="e-btn e-btn--ghost" type="button" onclick="history.length > 1 ? history.back() : location.assign('{{ $errHome }}')">Voltar</button>
        </div>
    </div>
</main>

<footer class="e-foot">
    @if ($errPlace === 'tenant')
        Site feito com {{ config('app.name') }}
    @else
        © {{ date('Y') }} {{ config('app.name') }}
    @endif
</footer>
</body>
</html>
