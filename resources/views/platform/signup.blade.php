@extends('layouts.public')

@section('title', 'Seja profissional · '.config('app.name'))

@php
    $money = fn (int $cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
    $field = 'w-full rounded-lg border border-line bg-surface px-3 py-2.5 outline-none focus:border-accent aria-invalid:border-danger';
@endphp

@section('content')
    <main class="mx-auto max-w-2xl px-5 py-10 sm:py-16">
        <a href="{{ route('platform.home') }}" class="text-sm text-ink-muted underline underline-offset-4">← {{ config('app.name') }}</a>
        <h1 class="mt-4 font-display text-4xl font-semibold sm:text-5xl">Crie a sua conta</h1>
        <p class="mt-2 text-ink-muted">Agenda online, pagamentos direto na sua conta Asaas e site próprio.</p>

        @if ($errors->any())
            <div class="mt-6 rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm" role="alert">
                <p class="font-semibold">Confira os campos abaixo.</p>
            </div>
        @endif

        {{-- Cupom: formulário próprio (GET) só com o código. Os dados do
             cadastro, inclusive a senha, nunca vão para a URL. --}}
        @if ($referrer && $referralDiscount > 0)
            <p class="mt-8 rounded-2xl border border-accent bg-accent/10 px-4 py-3 text-sm" role="status">
                Você veio por uma indicação de <strong>{{ $referrer->name }}</strong>: ganha <strong>R$ {{ number_format($referralDiscount / 100, 2, ',', '.') }}</strong> de desconto na 1ª mensalidade.
            </p>
        @endif

        <form method="GET" action="{{ route('platform.signup') }}" class="mt-8 space-y-2 rounded-2xl border border-line p-4">
            @if ($referrer)<input type="hidden" name="ref" value="{{ $referrer->referral_code }}">@endif
            <label for="cupom" class="text-sm font-medium">Tem cupom?</label>
            <div class="flex gap-2">
                <input id="cupom" name="cupom" value="{{ $couponCode }}" maxlength="40" autocapitalize="characters"
                       class="{{ $field }} uppercase" @if ($couponError) aria-invalid="true" aria-describedby="cupom-erro" @endif>
                <button type="submit" class="shrink-0 rounded-lg border border-line px-4 font-semibold hover:border-accent">Aplicar</button>
            </div>
            @if ($coupon)
                <p class="text-sm font-medium text-success" role="status">Cupom {{ $coupon->code }}: {{ $coupon->describe() }}.</p>
            @elseif ($couponError)
                <p id="cupom-erro" class="text-sm text-danger" role="alert">{{ $couponError }}</p>
            @endif
        </form>

        <form method="POST" action="{{ route('platform.signup.store') }}" class="mt-8 space-y-8">
            @csrf
            <div class="absolute -left-[9999px]" aria-hidden="true">
                <label>Não preencha <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>

            {{-- Plano --}}
            <fieldset>
                <legend class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Plano</legend>
                <div class="grid gap-3">
                    @foreach ($plans as $plan)
                        <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-line bg-surface-raised p-4 has-[:checked]:border-accent has-[:checked]:bg-accent/10">
                            <input type="radio" name="plan_id" value="{{ $plan->id }}" class="mt-1 accent-[var(--mbp-accent)]"
                                   @checked((int) old('plan_id', $selectedPlan) === $plan->id) required>
                            <span class="flex-1">
                                <span class="flex justify-between gap-3">
                                    <span class="font-medium">{{ $plan->name }}</span>
                                    <span class="font-semibold tabular-nums">{{ $money($plan->monthly_price_cents) }}/mês</span>
                                </span>
                                @if ($plan->description)
                                    <span class="mt-1 block text-sm text-ink-muted">{{ $plan->description }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('plan_id') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
            </fieldset>

            {{-- Negócio --}}
            <fieldset class="space-y-4">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Seu negócio</legend>

                <div class="space-y-1">
                    <label for="business_name" class="text-sm font-medium">Nome que aparece no site</label>
                    <input id="business_name" name="business_name" value="{{ old('business_name') }}" required maxlength="120" class="{{ $field }}"
                           @error('business_name') aria-invalid="true" aria-describedby="business_name-erro" @enderror>
                    @error('business_name') <p id="business_name-erro" class="text-sm text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1">
                    <label for="slug" class="text-sm font-medium">Endereço do seu site</label>
                    <div class="flex items-center rounded-lg border border-line bg-surface focus-within:border-accent">
                        <input id="slug" name="slug" value="{{ old('slug') }}" required minlength="3" maxlength="40" pattern="[a-z0-9]+(-[a-z0-9]+)*"
                               autocapitalize="none" spellcheck="false" class="min-w-0 flex-1 bg-transparent px-3 py-2.5 outline-none"
                               aria-describedby="slug-dica @error('slug') slug-erro @enderror" @error('slug') aria-invalid="true" @enderror>
                        <span class="shrink-0 pr-3 text-sm text-ink-muted">.{{ $domain }}</span>
                    </div>
                    <p id="slug-dica" class="text-xs text-ink-muted">Letras minúsculas, números e hífen. Exemplo: ana-terapias</p>
                    @error('slug') <p id="slug-erro" class="text-sm text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-1">
                        <label for="document" class="text-sm font-medium">CPF ou CNPJ</label>
                        <input id="document" name="document" value="{{ old('document') }}" required inputmode="numeric" maxlength="18" class="{{ $field }}"
                               aria-describedby="document-dica @error('document') document-erro @enderror" @error('document') aria-invalid="true" @enderror>
                        <p id="document-dica" class="text-xs text-ink-muted">Usado só na cobrança da mensalidade.</p>
                        @error('document') <p id="document-erro" class="text-sm text-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label for="whatsapp" class="text-sm font-medium">WhatsApp</label>
                        <input id="whatsapp" name="whatsapp" type="tel" value="{{ old('whatsapp') }}" required autocomplete="tel" class="{{ $field }}"
                               @error('whatsapp') aria-invalid="true" aria-describedby="whatsapp-erro" @enderror>
                        @error('whatsapp') <p id="whatsapp-erro" class="text-sm text-danger">{{ $message }}</p> @enderror
                    </div>
                </div>
            </fieldset>

            {{-- Acesso --}}
            <fieldset class="space-y-4">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Seu acesso</legend>

                <div class="space-y-1">
                    <label for="owner_name" class="text-sm font-medium">Seu nome</label>
                    <input id="owner_name" name="owner_name" value="{{ old('owner_name') }}" required autocomplete="name" class="{{ $field }}"
                           @error('owner_name') aria-invalid="true" aria-describedby="owner_name-erro" @enderror>
                    @error('owner_name') <p id="owner_name-erro" class="text-sm text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1">
                    <label for="email" class="text-sm font-medium">E-mail</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="{{ $field }}"
                           @error('email') aria-invalid="true" aria-describedby="email-erro" @enderror>
                    @error('email') <p id="email-erro" class="text-sm text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-1">
                        <label for="password" class="text-sm font-medium">Senha</label>
                        <input id="password" name="password" type="password" required minlength="10" autocomplete="new-password" class="{{ $field }}"
                               aria-describedby="password-dica @error('password') password-erro @enderror" @error('password') aria-invalid="true" @enderror>
                        <p id="password-dica" class="text-xs text-ink-muted">Mínimo de 10 caracteres.</p>
                        @error('password') <p id="password-erro" class="text-sm text-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label for="password_confirmation" class="text-sm font-medium">Repita a senha</label>
                        <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="{{ $field }}">
                    </div>
                </div>
            </fieldset>

            {{-- Cupom aplicado no formulário de cima. --}}
            <input type="hidden" name="coupon" value="{{ old('coupon', $coupon?->code) }}">
            @if ($referrer)<input type="hidden" name="ref" value="{{ $referrer->referral_code }}">@endif
            @error('coupon') <p class="text-sm text-danger" role="alert">Cupom: {{ $message }}</p> @enderror

            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="terms" value="1" required class="mt-1 accent-[var(--mbp-accent)]" @checked(old('terms'))>
                <span>Li e aceito os termos de uso. Declaro ser maior de idade.</span>
            </label>
            @error('terms') <p class="text-sm text-danger">{{ $message }}</p> @enderror

            <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">Criar conta</button>
            <p class="text-center text-xs text-ink-muted">Depois do cadastro você paga a 1ª mensalidade e o painel é liberado na hora.</p>
        </form>
    </main>
@endsection
