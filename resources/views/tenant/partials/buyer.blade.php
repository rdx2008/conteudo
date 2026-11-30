{{-- Dados de quem compra. Logado, só mostra quem é; sem login, pede nome, e-mail e WhatsApp. --}}
@if ($customer)
    <p class="text-sm text-ink-muted">Comprando como <strong class="text-ink">{{ $customer->name }}</strong> ({{ $customer->email }}).</p>
@else
    <div class="absolute -left-[9999px]" aria-hidden="true">
        <label>Não preencha <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
    </div>
    @foreach ([
        ['name', 'Nome', 'text', 'name'],
        ['email', 'E-mail', 'email', 'email'],
        ['phone', 'WhatsApp', 'tel', 'tel'],
    ] as [$field, $label, $type, $autocomplete])
        <div class="space-y-1">
            <label for="{{ $prefix }}-{{ $field }}" class="text-sm font-medium">{{ $label }}</label>
            <input id="{{ $prefix }}-{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field) }}" required
                   autocomplete="{{ $autocomplete }}"
                   class="w-full rounded-lg border border-line bg-surface px-3 py-2.5 outline-none focus:border-accent">
        </div>
    @endforeach
    <p class="text-xs text-ink-muted">Ao informar o WhatsApp, você aceita receber por ele os avisos dos seus horários e compras. Dá para recusar a qualquer momento em Minha conta.</p>
    <p class="text-xs text-ink-muted">
        Já comprou antes? <a href="{{ route('account.login') }}" class="underline underline-offset-4">Entre na sua conta</a>.
    </p>
@endif
