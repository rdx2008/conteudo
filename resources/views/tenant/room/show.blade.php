@extends('layouts.estudio')

@section('title', 'Sala de vídeo · '.$tenant->name)

@section('content')
    <main class="mx-auto flex min-h-screen max-w-6xl flex-col px-4 py-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="{{ $backUrl }}" class="text-sm text-ink-muted underline underline-offset-4">← Voltar</a>
                <h1 class="mt-1 font-display text-3xl font-semibold">{{ $session->booking->service->name }}</h1>
                <p class="text-sm text-ink-muted">
                    {{ $start->translatedFormat('l, d/m') }} às {{ $start->format('H:i') }} · {{ $session->scheduled_duration }} min ·
                    {{ $role === 'pro' ? 'com '.$session->customer->name : 'com '.$tenant->name }}
                </p>
            </div>

            <div id="painel-sessao" class="flex items-center gap-4 rounded-xl border border-line bg-surface-raised px-4 py-2 text-sm" aria-live="polite">
                <span><span class="text-ink-muted">Tempo</span> <strong id="tempo" class="tabular-nums">00:00</strong></span>
                <span><span class="text-ink-muted">Cobrado</span> <strong id="cobrado" class="tabular-nums">{{ $state['chargedSoFar'] }} min</strong></span>
                <span id="situacao" class="text-ink-muted">{{ $state['statusLabel'] }}</span>
                @if ($canJoin)
                    <button type="button" id="encerrar" class="rounded-lg border border-danger px-3 py-1.5 font-semibold text-danger">Encerrar sessão</button>
                @endif
            </div>
        </div>

        @if (! $jitsiConfigured)
            <p class="mt-6 rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm" role="alert">A vídeo chamada está indisponível no momento. Fale com a agência.</p>
        @elseif ($state['ended'])
            <section class="mt-6 rounded-2xl border border-line bg-surface-raised p-6">
                <h2 class="font-display text-2xl font-semibold">{{ $state['statusLabel'] }}</h2>
                <p class="mt-2 text-sm">Minutos cobrados: <strong>{{ $state['consumed'] }}</strong>. Devolvidos à carteira: <strong>{{ $state['refunded'] }}</strong>.</p>
            </section>
        @elseif (! $canJoin)
            <section class="mt-6 rounded-2xl border border-line bg-surface-raised p-6">
                @if ($session->booking->status !== \App\Enums\BookingStatus::Confirmed)
                    <p>Este agendamento está como <strong>{{ $session->booking->status->label() }}</strong>. A sala abre depois da confirmação.</p>
                @else
                    <p>A sala abre <strong>{{ $opensAt->translatedFormat('d/m') }} às {{ $opensAt->format('H:i') }}</strong>, 5 minutos antes do horário. Volte nesta página nesse momento.</p>
                @endif
            </section>
        @else
            <div id="sala" class="mt-4 min-h-[70vh] flex-1 overflow-hidden rounded-2xl border border-line bg-black"></div>
            <p class="mt-2 text-xs text-ink-muted">
                Cobrança em blocos de 15 minutos fechados. Se a conexão cair, você tem 2 minutos para voltar. A sessão termina sozinha ao fim do horário.
            </p>

            <section id="fim" class="mt-6 hidden rounded-2xl border border-line bg-surface-raised p-6" aria-live="assertive">
                <h2 id="fim-titulo" class="font-display text-2xl font-semibold">Sessão encerrada</h2>
                <p id="fim-texto" class="mt-2 text-sm"></p>
            </section>

            <script src="{{ $jitsiScript }}"></script>
            <script>
                (() => {
                    const csrf = @json(csrf_token());
                    const base = @json(route('room.show', $session));
                    const post = (path) => fetch(base + path, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                        credentials: 'same-origin',
                    }).then((r) => (r.ok ? r.json() : null)).catch(() => null);

                    const api = new JitsiMeetExternalAPI(@json($jitsiDomain), {
                        roomName: @json($session->room_name),
                        jwt: @json($token),
                        parentNode: document.getElementById('sala'),
                        width: '100%',
                        height: '100%',
                        userInfo: { displayName: @json($displayName) },
                        configOverwrite: { prejoinPageEnabled: false, disableDeepLinking: true },
                        interfaceConfigOverwrite: { SHOW_JITSI_WATERMARK: false },
                    });

                    let startedAt = @json($state['startedAt']);
                    let timer = null;

                    const render = (s) => {
                        if (!s) return;
                        startedAt = s.startedAt;
                        document.getElementById('cobrado').textContent = `${s.ended ? s.consumed : s.chargedSoFar} min`;
                        document.getElementById('situacao').textContent = s.started || s.ended
                            ? s.statusLabel
                            : (s.proIn && s.clientIn ? 'Começando' : 'Aguardando a outra pessoa entrar');

                        if (s.ended) {
                            clearInterval(timer);
                            clearInterval(clock);
                            api.dispose();
                            document.getElementById('sala').classList.add('hidden');
                            document.getElementById('encerrar')?.remove();
                            document.getElementById('fim').classList.remove('hidden');
                            document.getElementById('fim-titulo').textContent = s.statusLabel;
                            document.getElementById('fim-texto').textContent = `Minutos cobrados: ${s.consumed}. Devolvidos à carteira: ${s.refunded}.`;
                        }
                    };

                    const clock = setInterval(() => {
                        if (!startedAt) return;
                        const sec = Math.max(0, Math.floor(Date.now() / 1000) - startedAt);
                        document.getElementById('tempo').textContent = `${String(Math.floor(sec / 60)).padStart(2, '0')}:${String(sec % 60).padStart(2, '0')}`;
                    }, 1000);

                    api.addListener('videoConferenceJoined', () => post('/entrar').then(render));
                    timer = setInterval(() => post('/pulso').then(render), 20000);

                    document.getElementById('encerrar')?.addEventListener('click', () => {
                        const msg = @json($role === 'pro'
                            ? 'Encerrar a sessão? Só os blocos de 15 minutos já fechados são cobrados.'
                            : 'Encerrar a sessão? Se ainda não passou o 1º bloco de 15 minutos, ele é cobrado.');
                        if (window.confirm(msg)) post('/encerrar').then(render);
                    });
                })();
            </script>
        @endif
    </main>
@endsection
