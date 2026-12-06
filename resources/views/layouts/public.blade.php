@php($publicI18n = View::hasSection('i18n'))
<!DOCTYPE html>
<html lang="{{ $publicI18n && \App\Http\Middleware\SetPublicLocale::current() === 'en' ? 'en' : 'pt-BR' }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name'))</title>
    @hasSection('description')
        <meta name="description" content="@yield('description')">
    @endif
    @vite(['resources/css/app.css'])
    @if ($publicI18n)
        <x-lang-alternates />
        <style>
            .lang-switch { display: flex; gap: 6px; font-size: .72rem; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; }
            .lang-switch a { color: var(--color-ink-muted, #888); text-decoration: none; }
            .lang-switch a + a { padding-left: 6px; border-left: 1px solid currentColor; }
            .lang-switch a[aria-current] { color: var(--color-accent, currentColor); }
        </style>
    @endif
</head>
<body class="min-h-screen bg-surface text-ink antialiased">
@isset($ageGate)
    @include('age.popup', $ageGate)
@endisset
    @yield('content')
</body>
</html>
