<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title inertia>{{ config('app.name') }}</title>
    <script>
        // Aplica o tema antes de renderizar, para não piscar o tema errado.
        (function () {
            var t = null;
            try { t = localStorage.getItem('mbp_theme'); } catch (e) {}
            if (t !== 'light' && t !== 'dark') {
                t = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
            }
            document.documentElement.dataset.theme = t;
            var a = null;
            try { a = localStorage.getItem('mbp_accent'); } catch (e) {}
            if (a) { document.documentElement.dataset.accent = a; }
        })();
    </script>
    @if (request()->is('painel', 'painel/*'))
        {{-- Painel instalável como aplicativo (ícone na tela do celular). --}}
        <link rel="manifest" href="/painel-app/manifest.webmanifest">
        <link rel="apple-touch-icon" href="/painel-app/apple-touch-icon.png">
        <meta name="theme-color" content="#0d0d0d">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="Painel LUX">
        <script>
            // Guarda o convite de instalação até o painel montar o botão.
            window.addEventListener('beforeinstallprompt', function (e) {
                e.preventDefault();
                window.__pwaPrompt = e;
                window.dispatchEvent(new Event('pwa-ready'));
            });
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', function () {
                    navigator.serviceWorker.register('/painel-sw.js', { scope: '/painel' }).catch(function () {});
                });
            }
        </script>
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
</head>
<body class="antialiased">
    @inertia
</body>
</html>
