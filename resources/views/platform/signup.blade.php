@extends('layouts.plataforma')

@section('title', 'Seja profissional · '.config('app.name'))

@php
    $money = fn (int $cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
    $middle = $plans->count() > 2 ? 1 : null;
@endphp

@section('content')
    <main class="pf-split">
        {{-- Lado da foto: lembra o que ela ganha enquanto preenche. --}}
        <aside class="pf-side">
            <img src="{{ asset('plataforma/img/retrato.webp') }}" alt="" width="933" height="1400">
            <div class="pf-side__in">
                <span class="pg-kicker">Comece hoje</span>
                <p class="pf-side__h">Sua agenda. <em class="pg-gold">Seu dinheiro. Sua marca.</em></p>
                <ul class="pf-side__list">
                    <li>Sem comissão sobre as suas vendas</li>
                    <li>Pix e cartão direto na sua conta Asaas</li>
                    <li>Sem fidelidade: cancele quando quiser</li>
                    <li>Painel liberado assim que a 1ª mensalidade é paga</li>
                </ul>
            </div>
        </aside>

        <div class="pf-main">
            <h1 class="pf-h1">Crie a sua conta</h1>
            <p class="pf-lead">Agenda online, pagamentos direto na sua conta Asaas e site próprio.</p>

            @if ($errors->any())
                <div class="pf-alert pf-alert--bad" role="alert"><p><b>Confira os campos abaixo.</b></p></div>
            @endif

            @if ($referrer && $referralDiscount > 0)
                <p class="pf-alert pf-alert--gold" role="status">
                    Você veio por uma indicação de <strong>{{ $referrer->name }}</strong>: ganha <strong>R$ {{ number_format($referralDiscount / 100, 2, ',', '.') }}</strong> de desconto na 1ª mensalidade.
                </p>
            @endif

            {{-- Cupom: formulário próprio (GET) só com o código. Os dados do
                 cadastro, inclusive a senha, nunca vão para a URL. --}}
            <form method="GET" action="{{ route('platform.signup') }}" class="pf-coupon">
                @if ($referrer)<input type="hidden" name="ref" value="{{ $referrer->referral_code }}">@endif
                <label for="cupom" class="pf-label">Tem cupom?</label>
                <div class="pf-row">
                    <input id="cupom" name="cupom" value="{{ $couponCode }}" maxlength="40" autocapitalize="characters"
                           class="pf-in pf-in--upper" @if ($couponError) aria-invalid="true" aria-describedby="cupom-erro" @endif>
                    <button type="submit" class="pf-btn-sec">Aplicar</button>
                </div>
                @if ($coupon)
                    <p class="pf-ok" role="status">Cupom {{ $coupon->code }}: {{ $coupon->describe() }}.</p>
                @elseif ($couponError)
                    <p id="cupom-erro" class="pf-err" role="alert">{{ $couponError }}</p>
                @endif
            </form>

            <form method="POST" action="{{ route('platform.signup.store') }}" class="pf-form">
                @csrf
                <div class="pf-trap" aria-hidden="true">
                    <label>Não preencha <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>

                <fieldset class="pf-set">
                    <legend><span>1</span> Escolha o plano</legend>
                    <div class="pf-plans">
                        @foreach ($plans as $plan)
                            <label @class(['pf-plan', 'is-featured' => $loop->index === $middle])>
                                <input type="radio" name="plan_id" value="{{ $plan->id }}"
                                       @checked((int) old('plan_id', $selectedPlan) === $plan->id) required>
                                <span class="pf-plan__name">{{ $plan->name }}</span>
                                <span class="pf-plan__price">{{ $money($plan->monthly_price_cents) }}<small>/mês</small></span>
                                @if ($plan->description)
                                    <span class="pf-plan__desc">{{ $plan->description }}</span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                    @error('plan_id') <p class="pf-err">{{ $message }}</p> @enderror
                </fieldset>

                <fieldset class="pf-set">
                    <legend><span>2</span> Seu negócio</legend>

                    <div class="pf-field">
                        <label for="business_name" class="pf-label">Nome que aparece no site</label>
                        <input id="business_name" name="business_name" value="{{ old('business_name') }}" required maxlength="120" class="pf-in"
                               @error('business_name') aria-invalid="true" aria-describedby="business_name-erro" @enderror>
                        @error('business_name') <p id="business_name-erro" class="pf-err">{{ $message }}</p> @enderror
                    </div>

                    <div class="pf-field">
                        <label for="slug" class="pf-label">Endereço do seu site</label>
                        <div class="pf-in pf-in--group">
                            <input id="slug" name="slug" value="{{ old('slug') }}" required minlength="3" maxlength="40" pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                   autocapitalize="none" spellcheck="false"
                                   aria-describedby="slug-dica @error('slug') slug-erro @enderror" @error('slug') aria-invalid="true" @enderror>
                            <span>.{{ $domain }}</span>
                        </div>
                        <p id="slug-dica" class="pf-hint">Letras minúsculas, números e hífen. Exemplo: ana-terapias</p>
                        @error('slug') <p id="slug-erro" class="pf-err">{{ $message }}</p> @enderror
                    </div>

                    <div class="pf-cols">
                        <div class="pf-field">
                            <label for="document" class="pf-label">CPF ou CNPJ</label>
                            <input id="document" name="document" value="{{ old('document') }}" required inputmode="numeric" maxlength="18" class="pf-in"
                                   aria-describedby="document-dica @error('document') document-erro @enderror" @error('document') aria-invalid="true" @enderror>
                            <p id="document-dica" class="pf-hint">Usado só na cobrança da mensalidade.</p>
                            @error('document') <p id="document-erro" class="pf-err">{{ $message }}</p> @enderror
                        </div>
                        <div class="pf-field">
                            <label for="whatsapp" class="pf-label">WhatsApp</label>
                            <input id="whatsapp" name="whatsapp" type="tel" value="{{ old('whatsapp') }}" required autocomplete="tel" class="pf-in"
                                   @error('whatsapp') aria-invalid="true" aria-describedby="whatsapp-erro" @enderror>
                            @error('whatsapp') <p id="whatsapp-erro" class="pf-err">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </fieldset>

                <fieldset class="pf-set">
                    <legend><span>3</span> Seu acesso</legend>

                    <div class="pf-field">
                        <label for="owner_name" class="pf-label">Seu nome</label>
                        <input id="owner_name" name="owner_name" value="{{ old('owner_name') }}" required autocomplete="name" class="pf-in"
                               @error('owner_name') aria-invalid="true" aria-describedby="owner_name-erro" @enderror>
                        @error('owner_name') <p id="owner_name-erro" class="pf-err">{{ $message }}</p> @enderror
                    </div>

                    <div class="pf-field">
                        <label for="email" class="pf-label">E-mail</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="pf-in"
                               @error('email') aria-invalid="true" aria-describedby="email-erro" @enderror>
                        @error('email') <p id="email-erro" class="pf-err">{{ $message }}</p> @enderror
                    </div>

                    <div class="pf-cols">
                        <div class="pf-field">
                            <label for="password" class="pf-label">Senha</label>
                            <input id="password" name="password" type="password" required minlength="10" autocomplete="new-password" class="pf-in"
                                   aria-describedby="password-dica @error('password') password-erro @enderror" @error('password') aria-invalid="true" @enderror>
                            <p id="password-dica" class="pf-hint">Mínimo de 10 caracteres.</p>
                            @error('password') <p id="password-erro" class="pf-err">{{ $message }}</p> @enderror
                        </div>
                        <div class="pf-field">
                            <label for="password_confirmation" class="pf-label">Repita a senha</label>
                            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="pf-in">
                        </div>
                    </div>
                </fieldset>

                {{-- Cupom aplicado no formulário de cima. --}}
                <input type="hidden" name="coupon" value="{{ old('coupon', $coupon?->code) }}">
                @if ($referrer)<input type="hidden" name="ref" value="{{ $referrer->referral_code }}">@endif
                @error('coupon') <p class="pf-err" role="alert">Cupom: {{ $message }}</p> @enderror

                <label class="pf-check">
                    <input type="checkbox" name="terms" value="1" required @checked(old('terms'))>
                    <span>Li e aceito os termos de uso. Declaro ser maior de idade.</span>
                </label>
                @error('terms') <p class="pf-err">{{ $message }}</p> @enderror

                <button type="submit" class="pg-btn pg-btn--gold pg-btn--lg pg-btn--block">Criar conta <span aria-hidden="true">→</span></button>
                <p class="pf-fine">Depois do cadastro você paga a 1ª mensalidade e o painel é liberado na hora.</p>
            </form>
        </div>
    </main>
@endsection
