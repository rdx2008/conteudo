@php($luxeI18n = View::hasSection('i18n'))
<!DOCTYPE html>
<html lang="{{ $luxeI18n && \App\Http\Middleware\SetPublicLocale::current() === 'en' ? 'en' : 'pt-BR' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name'))</title>
    @hasSection('description')
        <meta name="description" content="@yield('description')">
        <meta property="og:description" content="@yield('description')">
    @endif
    <meta property="og:title" content="@yield('title', config('app.name'))">
    <meta property="og:type" content="website">
    @hasSection('og_image')
        <meta property="og:image" content="@yield('og_image')">
    @endif
    <meta name="theme-color" content="#0a0a0a">
    @if ($luxeI18n)
        <x-lang-alternates />
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    @vite(['resources/css/luxe.css', 'resources/js/luxe.js'])
    @stack('head')
</head>
<body class="lx">
@isset($ageGate)
    @include('age.popup', $ageGate)
@endisset
    <div class="lx-grain" aria-hidden="true"></div>
    @yield('content')
    @stack('body')
</body>
</html>
