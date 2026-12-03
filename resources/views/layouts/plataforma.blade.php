{{-- Páginas da plataforma no mesmo visual da home (preto, dourado e creme). --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', config('app.name'))</title>
@hasSection('description')<meta name="description" content="@yield('description')">@endif
<meta name="theme-color" content="#0d0d0d">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500;1,600&display=swap" rel="stylesheet">
@foreach (['home.css', 'telas.css'] as $css)
    <link rel="stylesheet" href="{{ asset('plataforma/'.$css) }}?v={{ filemtime(public_path('plataforma/'.$css)) }}">
@endforeach
</head>
<body class="pf">
<header class="pf-top">
    <a class="pg-brand" href="{{ route('platform.home') }}" aria-label="{{ config('app.name') }}">
        @if (file_exists(public_path('plataforma/logo.png')))
            <img src="{{ asset('plataforma/logo.png') }}" alt="{{ config('app.name') }}" width="360" height="113">
        @else
            <span class="pg-brand__txt">{{ config('app.name') }}</span>
        @endif
    </a>
    <a class="pf-back" href="{{ route('platform.home') }}"><span aria-hidden="true">←</span> Voltar para o site</a>
</header>
@yield('content')
</body>
</html>
