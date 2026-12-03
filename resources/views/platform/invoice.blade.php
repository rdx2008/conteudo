@extends('layouts.plataforma')

@section('title', $invoice->kindLabel().' '.$invoice->number.' · '.config('app.name'))

@use('App\Enums\InvoiceStatus')

@php
    $money = fn (int $cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
    $paid = $invoice->status === InvoiceStatus::Paid;
    $payable = $invoice->status->isPayable();
    // Etapas só na 1ª mensalidade: antes de pagar, ou logo depois da ativação.
    $first = $invoice->isSubscription() && ($tenant->activated_at === null
        || ($paid && $invoice->paid_at !== null && abs($tenant->activated_at->diffInSeconds($invoice->paid_at)) < 600));
@endphp

@section('content')
    <main class="pf-split pf-split--pay">
        <aside class="pf-side">
            <img src="{{ asset('plataforma/img/sorriso.webp') }}" alt="" width="1400" height="933">
            <div class="pf-side__in">
                <span class="pg-kicker">{{ $paid ? 'Tudo certo' : 'Falta pouco' }}</span>
                <p class="pf-side__h">
                    @if ($paid)
                        Seu painel <em class="pg-gold">está liberado.</em>
                    @else
                        Um pagamento e <em class="pg-gold">o painel é seu.</em>
                    @endif
                </p>
                <ul class="pf-side__list">
                    <li>Pix confirmado em segundos, sem precisar avisar ninguém</li>
                    <li>Cartão na página segura do Asaas</li>
                    <li>Sem fidelidade: cancele quando quiser</li>
                </ul>
            </div>
        </aside>

        <div class="pf-main">
            @if ($first)
                <ol class="pf-steps" aria-label="Etapas">
                    <li class="is-done">Cadastro</li>
                    <li @class(['is-done' => $paid, 'is-now' => ! $paid]) @if (! $paid) aria-current="step" @endif>Pagamento</li>
                    <li @class(['is-done' => $paid])>Painel liberado</li>
                </ol>
            @endif

            <h1 class="pf-h1">{{ $invoice->kindLabel() }}</h1>
            <p class="pf-lead">{{ $tenant->name }}</p>

            @if (session('success'))
                <div class="pf-alert pf-alert--good" role="status">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="pf-alert pf-alert--bad" role="alert">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <section class="pf-bill" aria-labelledby="fatura">
                <h2 id="fatura" class="pf-sr">Fatura {{ $invoice->number }}</h2>
                <ul>
                    @foreach ($invoice->items as $item)
                        <li>
                            <span>{{ $item->description }}</span>
                            <span @class(['is-discount' => $item->amount_cents < 0])>{{ $item->amount_cents < 0 ? '− '.$money(-$item->amount_cents) : $money($item->amount_cents) }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="pf-bill__total"><span>Total</span><b>{{ $money($invoice->total_cents) }}</b></p>
                <p class="pf-bill__meta">
                    Fatura {{ $invoice->number }} · vence em {{ $invoice->due_date->format('d/m/Y') }} ·
                    <span @class(['pf-tag', 'pf-tag--ok' => $paid, 'pf-tag--off' => ! $payable && ! $paid])>{{ $invoice->status->label() }}</span>
                </p>
            </section>

            @if ($paid)
                <section class="pf-done" role="status">
                    <span class="pf-done__icon" aria-hidden="true">✓</span>
                    <p class="pf-done__h">Pagamento confirmado!</p>
                    <p>Seu painel está liberado.</p>
                    <a href="{{ $panelUrl }}" class="pg-btn pg-btn--gold pg-btn--lg">Entrar no painel <span aria-hidden="true">→</span></a>
                </section>
            @elseif (! $payable)
                <p class="pf-alert pf-alert--muted">Esta fatura foi cancelada.</p>
            @elseif (! $available)
                <p class="pf-alert pf-alert--muted">O pagamento online está indisponível no momento. Fale com a agência.</p>
            @else
                @if ($pix)
                    <section class="pf-pix" aria-labelledby="pix" id="pix-box"
                             data-status-url="{{ route('platform.invoice.status', ['token' => $invoice->token]) }}">
                        <div class="pf-pix__head">
                            <h2 id="pix">Pague com Pix</h2>
                            <span class="pf-live" aria-hidden="true"><i></i> aguardando pagamento</span>
                        </div>
                        <div class="pf-pix__body">
                            @if ($pix->pix_qr)
                                <img src="data:image/png;base64,{{ $pix->pix_qr }}" alt="QR code do Pix de {{ $money($pix->amount_cents) }}" class="pf-qr">
                            @endif
                            <div class="pf-pix__how">
                                <ol>
                                    <li><span>Abra o app do seu banco e escolha <b>Pix</b>.</span></li>
                                    <li><span>Leia o QR code ou use o <b>copia e cola</b>.</span></li>
                                    <li><span>Pronto: esta página atualiza sozinha.</span></li>
                                </ol>
                                <p class="pf-pix__value">{{ $money($pix->amount_cents) }}</p>
                            </div>
                        </div>
                        @if ($pix->pix_copy_paste)
                            <label for="pix-code" class="pf-label">Pix copia e cola</label>
                            <div class="pf-copy">
                                <textarea id="pix-code" readonly rows="2" class="pf-in">{{ $pix->pix_copy_paste }}</textarea>
                                <button type="button" id="pix-copy" class="pg-btn pg-btn--gold">Copiar código</button>
                            </div>
                        @endif
                        <p class="pf-hint" aria-live="polite">Assim que o pagamento cair, esta página atualiza sozinha. <a href="{{ route('platform.invoice.show', ['token' => $invoice->token]) }}">Já paguei, atualizar</a></p>
                    </section>
                @endif

                <form method="POST" action="{{ route('platform.invoice.pay', ['token' => $invoice->token]) }}" class="pf-methods">
                    @csrf
                    <h2>{{ $pix ? 'Outra forma de pagamento' : 'Forma de pagamento' }}</h2>
                    <div class="pf-methods__grid">
                        @unless ($pix)
                            <button type="submit" name="method" value="pix" class="pf-method pf-method--main">
                                <b>Pix</b><span>Confirmado em segundos</span>
                            </button>
                        @endunless
                        <button type="submit" name="method" value="credit_card" class="pf-method">
                            <b>Cartão de crédito</b><span>Na página segura do Asaas</span>
                        </button>
                    </div>
                    <p class="pf-hint">O cartão é digitado na página segura do Asaas. Os dados do cartão não passam por este site.</p>
                </form>
            @endif
        </div>
    </main>

    @if (! $paid && $payable && $pix)
        <script>
            (() => {
                const box = document.getElementById('pix-box');
                const copy = document.getElementById('pix-copy');
                const code = document.getElementById('pix-code');

                copy?.addEventListener('click', async () => {
                    try { await navigator.clipboard.writeText(code.value); } catch { code.select(); document.execCommand('copy'); }
                    copy.textContent = 'Código copiado!';
                    setTimeout(() => (copy.textContent = 'Copiar código'), 2500);
                });

                let tries = 0;
                const timer = setInterval(async () => {
                    if (++tries > 360) return clearInterval(timer);
                    try {
                        const r = await fetch(box.dataset.statusUrl, { headers: { Accept: 'application/json' } });
                        if (r.ok && (await r.json()).paid) { clearInterval(timer); location.reload(); }
                    } catch {}
                }, 5000);
            })();
        </script>
    @endif
@endsection
