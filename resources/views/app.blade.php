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
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
</head>
<body class="antialiased">
    @inertia
</body>
</html>
