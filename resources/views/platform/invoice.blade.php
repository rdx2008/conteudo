@extends('layouts.public')

@section('title', ($invoice->isBoost() ? 'Destaque ' : 'Mensalidade ').$invoice->number.' · '.config('app.name'))

@use('App\Enums\InvoiceStatus')

@php
    $money = fn (int $cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
    $paid = $invoice->status === InvoiceStatus::Paid;
    $payable = $invoice->status->isPayable();
@endphp

@section('content')
    <main class="mx-auto max-w-xl px-5 py-10 sm:py-16">
        <p class="text-sm font-semibold uppercase tracking-widest text-accent">{{ config('app.name') }}</p>
        <h1 class="mt-2 font-display text-4xl font-semibold">{{ $invoice->isBoost() ? 'Destaque no diretório' : 'Mensalidade' }}</h1>
        <p class="mt-1 text-ink-muted">{{ $tenant->name }}</p>

        @if (session('success'))
            <div class="mt-6 rounded-xl border border-success/40 bg-success/10 px-4 py-3 text-sm" role="status">{{ session('success') }}</div>
        @endif

        @if ($errors->any())
            <div class="mt-6 rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm" role="alert">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <section class="mt-6 rounded-2xl border border-line bg-surface-raised p-6" aria-labelledby="fatura">
            <h2 id="fatura" class="sr-only">Fatura {{ $invoice->number }}</h2>
            <ul class="space-y-2 text-sm">
                @foreach ($invoice->items as $item)
                    <li class="flex justify-between gap-4">
                        <span>{{ $item->description }}</span>
                        <span class="tabular-nums {{ $item->amount_cents < 0 ? 'text-success' : '' }}">{{ $item->amount_cents < 0 ? '− '.$money(-$item->amount_cents) : $money($item->amount_cents) }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-4 flex justify-between border-t border-line pt-4 font-semibold">
                <span>Total</span>
                <span class="tabular-nums">{{ $money($invoice->total_cents) }}</span>
            </p>
            <p class="mt-1 text-xs text-ink-muted">
                Fatura {{ $invoice->number }} · vence em {{ $invoice->due_date->format('d/m/Y') }} · {{ $invoice->status->label() }}
            </p>
        </section>

        @if ($paid)
            <section class="mt-6 rounded-2xl border border-success/40 bg-success/10 p-6 text-center" role="status">
                <p class="font-display text-2xl font-semibold">Pagamento confirmado!</p>
                <p class="mt-1 text-sm">Seu painel está liberado.</p>
                <a href="{{ $panelUrl }}" class="mt-4 inline-block rounded-lg bg-accent px-5 py-2.5 font-semibold text-accent-ink">Entrar no painel</a>
            </section>
        @elseif (! $payable)
            <p class="mt-6 rounded-xl border border-line bg-surface-raised px-4 py-3 text-sm text-ink-muted">Esta fatura foi cancelada.</p>
        @elseif (! $available)
            <p class="mt-6 rounded-xl border border-line bg-surface-raised px-4 py-3 text-sm text-ink-muted">
                O pagamento online está indisponível no momento. Fale com a agência.
            </p>
        @else
            @if ($pix)
                <section class="mt-6 rounded-2xl border border-accent bg-surface-raised p-6 text-center" aria-labelledby="pix" id="pix-box"
                         data-status-url="{{ route('platform.invoice.status', ['token' => $invoice->token]) }}">
                    <h2 id="pix" class="font-display text-2xl font-semibold">Pague com Pix</h2>
                    @if ($pix->pix_qr)
                        <img src="data:image/png;base64,{{ $pix->pix_qr }}" alt="QR code do Pix de {{ $money($pix->amount_cents) }}" class="mx-auto mt-4 h-56 w-56 rounded-lg bg-white p-2">
                    @endif
                    @if ($pix->pix_copy_paste)
                        <label for="pix-code" class="mt-4 block text-left text-sm font-medium">Pix copia e cola</label>
                        <textarea id="pix-code" readonly rows="3" class="mt-1 w-full rounded-lg border border-line bg-surface px-3 py-2 text-xs break-all">{{ $pix->pix_copy_paste }}</textarea>
                        <button type="button" id="pix-copy" class="mt-2 w-full rounded-lg bg-accent px-4 py-2.5 font-semibold text-accent-ink">Copiar código</button>
                    @endif
                    <p class="mt-4 text-sm text-ink-muted" aria-live="polite">Assim que o pagamento cair, esta página atualiza sozinha.</p>
                    <a href="{{ route('platform.invoice.show', ['token' => $invoice->token]) }}" class="mt-2 inline-block text-sm underline underline-offset-4">Já paguei, atualizar</a>
                </section>
            @endif

            <form method="POST" action="{{ route('platform.invoice.pay', ['token' => $invoice->token]) }}" class="mt-6 space-y-4 rounded-2xl border border-line p-6">
                @csrf
                <h2 class="font-display text-2xl font-semibold">{{ $pix ? 'Outra forma de pagamento' : 'Forma de pagamento' }}</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    @unless ($pix)
                        <button type="submit" name="method" value="pix" class="rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">Gerar Pix</button>
                    @endunless
                    <button type="submit" name="method" value="credit_card" class="rounded-lg border border-line px-4 py-3 font-semibold">Pagar com cartão</button>
                </div>
                <p class="text-xs text-ink-muted">O cartão é digitado na página segura do Asaas. Os dados do cartão não passam por este site.</p>
            </form>
        @endif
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
