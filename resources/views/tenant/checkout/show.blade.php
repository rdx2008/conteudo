@extends('layouts.estudio')

@section('title', __('Pagamento').' · '.$tenant->name)
@section('i18n', 'on')

@use('App\Enums\OrderStatus')
@use('App\Enums\PaymentMethod')

@php
    $money = fn (int $cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
    $paid = $order->status === OrderStatus::Paid;
    $payable = $order->isPayable();
    $en = \App\Http\Middleware\SetPublicLocale::current() === 'en';
    $foreignChecked = null;
@endphp

@section('content')
    <main class="mx-auto max-w-xl px-5 py-10 sm:py-16">
        <a href="{{ $bookingToken ? route('booking.manage', ['token' => $bookingToken]) : route('tenant.site') }}" class="text-sm text-ink-muted underline underline-offset-4">← {{ __('Voltar') }}</a>
        <h1 class="mt-4 font-display text-4xl font-semibold">{{ __('Pagamento') }}</h1>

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

        <section class="mt-6 rounded-2xl border border-line bg-surface-raised p-6" aria-labelledby="resumo">
            <h2 id="resumo" class="sr-only">{{ __('Resumo do pedido') }}</h2>
            <ul class="space-y-2 text-sm">
                @foreach ($items as $item)
                    <li class="flex justify-between gap-4">
                        <span>{{ $item->description }}</span>
                        <span class="tabular-nums">{{ $money($item->amount_cents) }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-4 flex justify-between border-t border-line pt-4 font-semibold">
                <span>{{ __('Total') }}</span>
                <span class="tabular-nums">{{ $money($order->total_cents) }}</span>
            </p>
            <p class="mt-1 text-xs text-ink-muted">{{ __('Pedido :numero · pagamento direto para :nome', ['numero' => $order->number, 'nome' => $tenant->name]) }}</p>
        </section>

        @if ($paid)
            <section class="mt-6 rounded-2xl border border-success/40 bg-success/10 p-6 text-center" role="status">
                <p class="font-display text-2xl font-semibold">{{ __('Pagamento confirmado!') }}</p>
                @if ($bookingToken)
                    <a href="{{ route('booking.manage', ['token' => $bookingToken]) }}" class="mt-4 inline-block rounded-lg bg-accent px-5 py-2.5 font-semibold text-accent-ink">{{ __('Ver meu agendamento') }}</a>
                @else
                    <p class="mt-2 text-sm">{{ __('Enviamos um link de acesso para o seu WhatsApp e e-mail.') }}</p>
                    <a href="{{ route('account.index') }}" class="mt-4 inline-block rounded-lg bg-accent px-5 py-2.5 font-semibold text-accent-ink">{{ __('Ir para minha conta') }}</a>
                @endif
            </section>
        @elseif (! $payable)
            <p class="mt-6 rounded-xl border border-line bg-surface-raised px-4 py-3 text-sm text-ink-muted">
                {{ __('Este pedido não está mais aberto para pagamento. Se você já pagou, o valor vira crédito com a profissional.') }}
            </p>
        @elseif ($methods === [])
            <p class="mt-6 rounded-xl border border-line bg-surface-raised px-4 py-3 text-sm text-ink-muted">
                {{ __('O pagamento online está indisponível no momento. Fale com :nome para combinar o pagamento.', ['nome' => $tenant->name]) }}
            </p>
        @else
            @if ($expiresAt)
                <p class="mt-4 text-sm text-ink-muted">{{ __('Pague até') }} <strong>{{ $expiresAt->format($en ? 'M j, H:i' : 'd/m H:i') }}</strong>.@if ($releasesSlot) {{ __('Depois disso o horário é liberado.') }}@endif</p>
            @endif

            @if ($pix)
                <section class="mt-6 rounded-2xl border border-accent bg-surface-raised p-6 text-center" aria-labelledby="pix" data-status-url="{{ route('checkout.status', ['token' => $order->token]) }}" id="pix-box">
                    <h2 id="pix" class="font-display text-2xl font-semibold">{{ __('Pague com Pix') }}</h2>
                    <p class="mt-1 text-sm text-ink-muted">{{ __('Abra o app do banco e escaneie o código, ou use o Pix copia e cola.') }}</p>

                    @if ($pix->pix_qr)
                        <img src="data:image/png;base64,{{ $pix->pix_qr }}" alt="{{ __('QR code do Pix de :valor', ['valor' => $money($pix->amount_cents)]) }}" class="mx-auto mt-4 h-56 w-56 rounded-lg bg-white p-2">
                    @endif

                    @if ($pix->pix_copy_paste)
                        <label for="pix-code" class="mt-4 block text-left text-sm font-medium">{{ __('Pix copia e cola') }}</label>
                        <textarea id="pix-code" readonly rows="3" class="mt-1 w-full rounded-lg border border-line bg-surface px-3 py-2 text-xs break-all">{{ $pix->pix_copy_paste }}</textarea>
                        <button type="button" id="pix-copy" class="mt-2 w-full rounded-lg bg-accent px-4 py-2.5 font-semibold text-accent-ink">{{ __('Copiar código') }}</button>
                    @endif

                    <p id="pix-wait" class="mt-4 text-sm text-ink-muted" aria-live="polite">{{ __('Assim que o pagamento cair, esta página atualiza sozinha.') }}</p>
                    <a href="{{ route('checkout.show', ['token' => $order->token]) }}" class="mt-2 inline-block text-sm underline underline-offset-4">{{ __('Já paguei, atualizar') }}</a>
                </section>
            @endif

            <form method="POST" action="{{ route('checkout.pay', ['token' => $order->token]) }}" class="mt-6 space-y-4 rounded-2xl border border-line p-6">
                @csrf
                <h2 class="font-display text-2xl font-semibold">{{ $pix ? __('Outra forma de pagamento') : __('Forma de pagamento') }}</h2>

                @if ($needsCpf)
                    @php($foreignOn = $foreignPayers && in_array(PaymentMethod::CreditCard, $methods, true))
                    @php($foreignChecked = $foreignOn && (old('foreign') !== null ? (bool) old('foreign') : $en))
                    @if ($foreignOn)
                        <label class="flex items-start gap-2 text-sm">
                            <input type="checkbox" name="foreign" value="1" data-foreign @checked($foreignChecked) class="mt-1 accent-[var(--accent,currentColor)]">
                            <span>{{ __('Sou estrangeiro e não tenho CPF') }}
                                <span class="block text-xs text-ink-muted">{{ __('Você paga com cartão internacional na página segura do Asaas.') }}</span>
                            </span>
                        </label>
                    @endif
                    <div class="space-y-1" data-cpf-box @if ($foreignChecked) hidden @endif>
                        <label for="cpf" class="text-sm font-medium">CPF</label>
                        <input id="cpf" name="cpf" inputmode="numeric" autocomplete="off" value="{{ old('cpf') }}" @if (! $foreignChecked) required @endif maxlength="14" placeholder="000.000.000-00"
                               class="w-full rounded-lg border border-line bg-surface px-3 py-2.5 outline-none focus:border-accent" aria-describedby="cpf-dica">
                        <p id="cpf-dica" class="text-xs text-ink-muted">{{ __('Exigido pelo banco para gerar a cobrança.') }}</p>
                    </div>
                @else
                    <p class="text-sm text-ink-muted">{{ __('CPF já informado.') }}</p>
                @endif

                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($methods as $method)
                        @if (! ($pix && $method === PaymentMethod::Pix))
                            <button type="submit" name="method" value="{{ $method->value }}" @if ($method === PaymentMethod::Pix) data-pix-btn @if ($foreignChecked ?? false) hidden @endif @endif class="rounded-lg {{ $loop->first && ! $pix ? 'bg-accent text-accent-ink' : 'border border-line' }} px-4 py-3 font-semibold">
                                {{ $method === PaymentMethod::Pix ? __('Gerar Pix') : __('Pagar com cartão') }}
                            </button>
                        @endif
                    @endforeach
                </div>

                @if (in_array(PaymentMethod::CreditCard, $methods, true))
                    <p class="text-xs text-ink-muted">{{ __('O cartão é digitado na página segura do Asaas. Os dados do cartão não passam por este site.') }}</p>
                @endif
            </form>
        @endif
    </main>

    @if ($foreignChecked !== null)
        <script>
            (() => {
                // Estrangeiro sem CPF: esconde o CPF e o Pix, fica só o cartão.
                const box = document.querySelector('[data-foreign]');
                if (!box) return;
                const cpf = document.querySelector('[data-cpf-box]');
                const input = document.getElementById('cpf');
                const sync = () => {
                    cpf.hidden = box.checked;
                    input.required = !box.checked;
                    document.querySelectorAll('[data-pix-btn]').forEach((b) => (b.hidden = box.checked));
                };
                box.addEventListener('change', sync);
                sync();
            })();
        </script>
    @endif

    @if (! $paid && $payable && $pix)
        <script>
            (() => {
                const box = document.getElementById('pix-box');
                const copy = document.getElementById('pix-copy');
                const code = document.getElementById('pix-code');

                copy?.addEventListener('click', async () => {
                    try { await navigator.clipboard.writeText(code.value); } catch { code.select(); document.execCommand('copy'); }
                    copy.textContent = @json(__('Código copiado!'));
                    setTimeout(() => (copy.textContent = @json(__('Copiar código'))), 2500);
                });

                // Consulta o pedido a cada 5 s por até 30 min.
                let tries = 0;
                const timer = setInterval(async () => {
                    if (++tries > 360) return clearInterval(timer);
                    try {
                        const r = await fetch(box.dataset.statusUrl, { headers: { Accept: 'application/json' } });
                        if (r.ok && (await r.json()).paid) {
                            clearInterval(timer);
                            location.reload();
                        }
                    } catch {}
                }, 5000);
            })();
        </script>
    @endif
@endsection
