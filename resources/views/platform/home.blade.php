@extends('layouts.luxe')

@use('App\Support\Money')

@section('title', config('app.name').' · A plataforma das profissionais do toque')
@section('description', 'Agenda com pré-pagamento, pacotes, planos VIP, conteúdo exclusivo, vídeo chamada e site próprio com a sua marca.')
@section('og_image', asset('site-assets/casal-vermelho.webp'))

@section('content')
    <header class="lx-header" data-lx-header>
        <a href="{{ route('platform.home') }}" class="lx-brand"><span>{{ config('app.name') }}</span></a>
        <nav class="lx-nav" data-lx-nav aria-label="Principal">
            <a href="#recursos">Recursos</a>
            <a href="#como-funciona">Como funciona</a>
            @if ($plans->isNotEmpty())
                <a href="#planos">Planos</a>
            @endif
            <a href="{{ route('platform.signup') }}" class="lx-nav-cta">Quero ser profissional</a>
        </nav>
        <button type="button" class="lx-burger" data-lx-burger aria-label="Abrir menu">☰</button>
    </header>

    <x-luxe.hero
        :video="asset('site-assets/hero.mp4')"
        :image="asset('site-assets/casal-vermelho.webp')"
        eyebrow="Plataforma para profissionais"
        title="Sua arte merece"
        highlight="um palco à altura"
        lead="Agenda com pré-pagamento, pacotes, VIP, conteúdo exclusivo e vídeo chamada. Tudo com a sua marca, em um site que encanta antes do primeiro toque."
        next="manifesto"
    >
        <a href="{{ route('platform.signup') }}" class="lx-btn lx-btn-gold">✦ Começar agora</a>
        <a href="#recursos" class="lx-btn lx-btn-ghost">Conhecer recursos</a>
    </x-luxe.hero>

    <div class="lx-marquee" aria-hidden="true">
        <div class="lx-marquee-track">
            @foreach (range(1, 2) as $_)
                @foreach (['Discrição', 'Elegância', 'Autonomia', 'Presença', 'Sigilo', 'Exclusividade'] as $word)
                    <span>{{ $word }}</span><span class="dot">✦</span>
                @endforeach
            @endforeach
        </div>
    </div>

    <section class="lx-section" id="manifesto">
        <div class="lx-editorial">
            <div class="lx-frame lx-reveal">
                <img src="{{ asset('site-assets/retrato-vinho.webp') }}" alt="" loading="lazy">
            </div>
            <div class="lx-reveal lx-d1">
                <span class="lx-kicker"><b>I</b> Manifesto</span>
                <h2 class="lx-title">Feita para quem vive do encanto</h2>
                <div class="lx-text" style="margin:0">
                    <p>Você dedica tempo, técnica e presença a cada atendimento. A plataforma cuida do resto: <strong>agenda, cobrança, lembretes e vitrine</strong>, com o cuidado e a discrição que o seu trabalho pede.</p>
                    <p>Clientes pagam antes, recebem confirmação no WhatsApp e voltam pelos seus pacotes. Você só aparece para o que importa.</p>
                </div>
                <p class="lx-sign">Menos bastidor, mais experiência.</p>
            </div>
        </div>
    </section>

    <section class="lx-section" id="recursos">
        <span class="lx-kicker lx-reveal"><b>II</b> Recursos</span>
        <h2 class="lx-title lx-reveal">Tudo o que o seu atendimento precisa</h2>

        <div class="lx-grid lx-reveal lx-d1">
            @foreach ([
                ['Agenda com pré-pagamento', 'Horários livres em tempo real, sinal ou valor cheio no Pix e no cartão, e política de cancelamento automática.'],
                ['Pacotes e planos VIP', 'Venda horas antecipadas e assinaturas mensais. O saldo fica na carteira do cliente e é usado ao agendar.'],
                ['Packs exclusivos', 'Fotos e vídeos protegidos, com marca d’água, links que expiram e confirmação de maioridade.'],
                ['Vídeo chamada', 'Sala privada cobrada em minutos, com reserva no agendamento e devolução do que não for usado.'],
                ['WhatsApp automático', 'Confirmações, lembretes e avisos saem do seu número, com textos que você mesma edita.'],
                ['Site, link na bio e domínio', 'Um site como este com a sua marca, link na bio com contagem de cliques e o seu próprio domínio.'],
            ] as $i => [$title, $text])
                <article class="lx-feature">
                    <span class="n">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
                    <h3>{{ $title }}</h3>
                    <p>{{ $text }}</p>
                </article>
            @endforeach
        </div>
    </section>

    <section class="lx-quote" style="--quote-img: url('{{ asset('site-assets/casal-neon.webp') }}')">
        <blockquote class="lx-reveal">Você cuida do encanto.<br>A plataforma cuida do resto.</blockquote>
        <cite class="lx-reveal lx-d1">{{ config('app.name') }}</cite>
    </section>

    <section class="lx-section" id="como-funciona">
        <span class="lx-kicker lx-reveal"><b>III</b> Como funciona</span>
        <h2 class="lx-title lx-reveal">Do cadastro ao primeiro atendimento</h2>

        <div class="lx-steps">
            <div class="lx-step lx-reveal">
                <h3>Escolha seu plano</h3>
                <p>Cadastro em minutos. Comece com o essencial e acrescente módulos quando quiser.</p>
            </div>
            <div class="lx-step lx-reveal lx-d1">
                <h3>Dê a sua cara</h3>
                <p>Logo, fotos, textos e serviços no seu painel. O site fica no ar com o seu endereço.</p>
            </div>
            <div class="lx-step lx-reveal lx-d2">
                <h3>Receba e atenda</h3>
                <p>Clientes agendam e pagam pelo site. O dinheiro cai direto na sua conta Asaas.</p>
            </div>
        </div>
    </section>

    @if ($plans->isNotEmpty())
        <section class="lx-section" id="planos">
            <span class="lx-kicker lx-reveal"><b>IV</b> Planos</span>
            <h2 class="lx-title lx-reveal">Escolha o seu ritmo</h2>

            <div class="lx-cards">
                @foreach ($plans as $plan)
                    @php($featured = $plans->count() > 2 && $loop->index === 1)
                    <article @class(['lx-card', 'lx-reveal', 'is-featured' => $featured, 'lx-d'.min($loop->index, 3) => $loop->index > 0])>
                        <h3>{{ $plan->name }}</h3>
                        <div class="price">{{ Money::brl($plan->monthly_price_cents) }}<small>/mês</small></div>
                        <ul>
                            @foreach ($plan->modules() as $module)
                                <li>{{ $module->label() }}</li>
                            @endforeach
                            @if ($plan->custom_domain_cents === 0)
                                <li>Domínio próprio incluso</li>
                            @elseif ($plan->custom_domain_cents !== null)
                                <li>Domínio próprio: + {{ Money::brl($plan->custom_domain_cents) }}/mês</li>
                            @endif
                        </ul>
                        <a href="{{ route('platform.signup', ['plano' => $plan->id]) }}" @class(['lx-btn', 'lx-btn-gold' => $featured, 'lx-btn-ghost' => ! $featured])>Assinar {{ $plan->name }}</a>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <section class="lx-section lx-final">
        <span class="lx-kicker lx-reveal"><b>✦</b> Seu próximo capítulo</span>
        <h2 class="lx-title lx-reveal">Pronta para atender em outro nível?</h2>
        <div class="lx-panel lx-reveal lx-d1">
            <p class="lx-text" style="margin-bottom:30px">Crie sua conta, configure o essencial e publique seu site ainda hoje. Sem fidelidade.</p>
            <a href="{{ route('platform.signup') }}" class="lx-btn lx-btn-gold">✦ Quero ser profissional</a>
        </div>
    </section>

    <footer class="lx-footer">
        <p class="seal">Discrição ✦ Segurança ✦ Exclusividade</p>
        <p>Plataforma para profissionais maiores de 18 anos.</p>
        <p>&copy; {{ now()->year }} {{ config('app.name') }}. Todos os direitos reservados.</p>
    </footer>

    <div class="lx-float">
        <a href="{{ route('platform.signup') }}" class="lx-btn lx-btn-gold">✦ Começar</a>
    </div>
@endsection
