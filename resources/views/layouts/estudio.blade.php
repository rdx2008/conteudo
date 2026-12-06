{{-- Páginas públicas da profissional: agendar, pacotes, VIP, packs, conta.
     Visual escuro com a cor dela e o monograma das iniciais, sem fotos. --}}
@php
    $studioTenant = \App\Support\Studio::tenant();
    $studioName = $studioTenant?->name ?? config('app.name');
    $studioAccent = \App\Support\Studio::accent();
    $studioInitials = \App\Support\Studio::initials($studioName);
    // Só as páginas já traduzidas (@section('i18n')) mostram a troca PT | EN.
    $studioI18n = View::hasSection('i18n');
    $studioLang = $studioI18n && \App\Http\Middleware\SetPublicLocale::current() === 'en' ? 'en' : 'pt-BR';
@endphp
<!DOCTYPE html>
<html lang="{{ $studioLang }}" data-theme="estudio">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $studioName)</title>
    @hasSection('description')
        <meta name="description" content="@yield('description')">
    @endif
    <meta name="theme-color" content="#0d0d0d">
    @stack('head')
    @if ($studioI18n)
        <x-lang-alternates />
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500;1,600&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="{{ asset('plataforma/estudio.css') }}?v={{ filemtime(public_path('plataforma/estudio.css')) }}">
    <style>:root { --st-accent: {{ $studioAccent }}; --st-accent-ink: {{ \App\Support\Studio::accentInk($studioAccent) }}; }</style>
</head>
<body class="st">
@isset($ageGate)
    @include('age.popup', $ageGate)
@endisset
    <div class="st-sky" aria-hidden="true">
        <span class="st-orb st-orb--a"></span><span class="st-orb st-orb--b"></span>
        <span class="st-mono">{{ $studioInitials }}</span>
    </div>

    <header class="st-top">
        <a class="st-brand" href="{{ $studioTenant ? route('tenant.site') : url('/') }}">
            <span class="st-seal" aria-hidden="true">{{ $studioInitials }}</span>
            <span class="st-brand__name">{{ $studioName }}</span>
        </a>
        @if ($studioTenant)
            <nav class="st-nav" aria-label="{{ __('Atalhos') }}">
                <a href="{{ route('tenant.site') }}">{{ __('Site') }}</a>
                @if (Route::has('booking.index'))
                    <a href="{{ route('booking.index') }}">{{ __('Agendar') }}</a>
                @endif
                <a href="{{ route('account.index') }}">{{ __('Minha conta') }}</a>
            </nav>
        @endif
        @if ($studioI18n)
            <x-lang-switch />
        @endif
    </header>

    <div class="st-body">
        @yield('content')
    </div>

    <footer class="st-foot">
        <span>{{ $studioName }} · {{ __('atendimento para maiores de 18 anos') }}</span>
        <span>{{ __('Feito com :app', ['app' => config('app.name')]) }}</span>
    </footer>
</body>
</html>
