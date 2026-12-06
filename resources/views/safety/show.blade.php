@php
    $accent = \App\Support\Studio::accent();
    $ink = \App\Support\Studio::accentInk($accent);
    $flash = session('safety');
    $state = match (true) {
        $flash === 'help' || ($check->help_at !== null && $check->ok_at === null) => 'help',
        $check->ok_at !== null => 'ok',
        default => 'open',
    };
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<meta name="theme-color" content="#0b0a0a">
<title>Segurança · {{ $tenant->name }}</title>
<style>
:root { --a: {{ $accent }}; --a-ink: {{ $ink }}; }
*, *::before, *::after { box-sizing: border-box; }
body { margin: 0; min-height: 100vh; font: 400 16px/1.55 system-ui, -apple-system, "Segoe UI", sans-serif; color: #f4efe6; background: radial-gradient(60% 40% at 50% 0%, color-mix(in srgb, var(--a) 18%, transparent), transparent 70%), #0b0a0a; display: grid; place-items: center; padding: 24px 18px; }
main { width: 100%; max-width: 420px; text-align: center; }
.sg-icon { width: 64px; height: 64px; margin: 0 auto 14px; display: grid; place-items: center; border-radius: 50%; border: 1px solid var(--a); color: var(--a); }
.sg-kicker { margin: 0; font-size: .72rem; font-weight: 600; letter-spacing: .26em; text-transform: uppercase; color: var(--a); }
h1 { margin: 8px 0 6px; font: 600 1.6rem/1.2 Georgia, serif; }
.sg-info { margin: 18px 0 22px; padding: 14px 16px; border-radius: 14px; background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.08); text-align: left; font-size: .95rem; }
.sg-info div { display: flex; justify-content: space-between; gap: 12px; padding: 4px 0; }
.sg-info span:first-child { color: rgba(244,239,230,.6); }
.sg-btn { display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%; min-height: 64px; margin-top: 12px; border: 0; border-radius: 16px; font-family: inherit; font-size: 1.1rem; font-weight: 600; line-height: 1.2; cursor: pointer; text-decoration: none; }
.sg-ok { background: #2bc155; color: #062b12; }
.sg-help { background: transparent; color: #ff6b81; border: 2px solid #ff6b81; }
.sg-help.is-armed { background: #f72b50; color: #fff; border-color: #f72b50; animation: sg-pulse 1s ease-in-out infinite; }
.sg-call { background: rgba(255,255,255,.07); color: #f4efe6; min-height: 52px; font-size: 1rem; }
@keyframes sg-pulse { 50% { box-shadow: 0 0 0 8px rgba(247,43,80,.25); } }
@media (prefers-reduced-motion: reduce) { .sg-help.is-armed { animation: none; } }
.sg-note { margin: 16px 0 0; font-size: .85rem; color: rgba(244,239,230,.6); }
.sg-state { padding: 16px; border-radius: 14px; margin-bottom: 8px; font-weight: 600; }
.sg-state--ok { background: rgba(43,193,85,.14); color: #6fe39a; }
.sg-state--help { background: rgba(247,43,80,.16); color: #ff8fa0; }
:focus-visible { outline: 3px solid var(--a); outline-offset: 3px; }
</style>
</head>
<body>
<main>
    <div class="sg-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/></svg>
    </div>
    <p class="sg-kicker">Segurança</p>
    <h1>
        @if ($state === 'ok') Tudo certo, {{ strtok($tenant->name, ' ') }}
        @elseif ($state === 'help') Aviso enviado
        @else Atendimento em andamento
        @endif
    </h1>

    <div class="sg-info">
        <div><span>Cliente</span><strong>{{ $client }}</strong></div>
        <div><span>Serviço</span><span>{{ $service }}</span></div>
        <div><span>Horário</span><span>{{ $start }} às {{ $end }}</span></div>
        <div><span>Acompanhando</span><span>{{ $contact }}</span></div>
    </div>

    @if ($state === 'ok')
        <p class="sg-state sg-state--ok" role="status">{{ $contact }} foi avisado(a) de que está tudo bem.</p>
    @elseif ($state === 'help')
        <p class="sg-state sg-state--help" role="alert">{{ $contact }} recebeu o pedido de ajuda agora.</p>
        <a class="sg-btn sg-call" href="tel:190">Ligar 190</a>
        <form method="post" action="{{ route('safety.ok', $check->token) }}">
            @csrf
            <button class="sg-btn sg-ok" type="submit">Já estou bem</button>
        </form>
    @else
        <form method="post" action="{{ route('safety.ok', $check->token) }}">
            @csrf
            <button class="sg-btn sg-ok" type="submit">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                Terminei, está tudo bem
            </button>
        </form>
        <form method="post" action="{{ route('safety.help', $check->token) }}" data-help>
            @csrf
            <button class="sg-btn sg-help" type="submit" data-help-btn>Preciso de ajuda</button>
        </form>
        <p class="sg-note">Se não confirmar até <strong>{{ $due }}</strong>, {{ $contact }} recebe um alerta.</p>
    @endif
</main>
<script>
// Dois toques para pedir ajuda: evita alarme por toque sem querer.
(function () {
    var form = document.querySelector('[data-help]');
    if (!form) return;
    var btn = form.querySelector('[data-help-btn]');
    var armed = false, timer;
    form.addEventListener('submit', function (e) {
        if (armed) return;
        e.preventDefault();
        armed = true;
        btn.classList.add('is-armed');
        btn.textContent = 'Toque de novo para avisar';
        timer = setTimeout(function () { armed = false; btn.classList.remove('is-armed'); btn.textContent = 'Preciso de ajuda'; }, 5000);
    });
})();
</script>
</body>
</html>
