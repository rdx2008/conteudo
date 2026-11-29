<!DOCTYPE html>
<html lang="pt-BR" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name'))</title>
    @hasSection('description')
        <meta name="description" content="@yield('description')">
    @endif
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-surface text-ink antialiased">
    @yield('content')
</body>
</html>
