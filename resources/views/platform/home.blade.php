<!DOCTYPE html>
<html lang="pt-BR" class="no-js">
@use('App\Support\Money')
@php
    $brand = config('app.name');
    $hasLogo = file_exists(public_path('plataforma/logo.png'));
    $signup = route('platform.signup');
    $directoryUrl = route('directory.home');
    $testimonials = array_values(array_filter((array) config('platform.home.testimonials', [])));
@endphp
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $brand }} · Agenda online, pagamentos e site próprio para profissionais autônomas</title>
<meta name="description" content="Agenda online com pré-pagamento, Pix e cartão direto na sua conta, WhatsApp automático, pacotes, planos VIP, conteúdo protegido e site com a sua marca. Sem comissão sobre as suas vendas.">
<meta name="theme-color" content="#0d0d0d">
<meta property="og:title" content="{{ $brand }} · Pare de perder clientes. Comece a faturar de verdade.">
<meta property="og:description" content="Tudo o que a profissional autônoma precisa em um único painel, sem comissão sobre as vendas.">
<meta property="og:type" content="website">
<meta property="og:image" content="{{ asset('plataforma/og-site.jpg') }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="{{ config('app.name') }}: agenda online, Pix e cartão, WhatsApp automático e site próprio, sem comissão.">
<meta property="og:site_name" content="{{ config('app.name') }}">
<meta property="og:locale" content="pt_BR">
<meta property="og:url" content="{{ url()->current() }}">
<meta name="twitter:card" content="summary_large_image">
<link rel="canonical" href="{{ route('platform.home') }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500;1,600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('plataforma/home.css') }}?v={{ filemtime(public_path('plataforma/home.css')) }}">
<link rel="stylesheet" href="{{ asset('plataforma/cenas.css') }}?v={{ filemtime(public_path('plataforma/cenas.css')) }}">
<script>document.documentElement.className = 'js';</script>
</head>
<body>
<a class="pg-skip" href="#conteudo">Pular para o conteúdo</a>

{{-- ── Topo ───────────────────────────────────────────────── --}}
<header class="pg-header" data-header>
    <div class="pg-wrap pg-header__in">
        <a class="pg-brand" href="{{ route('platform.home') }}" aria-label="{{ $brand }}">
            @if ($hasLogo)
                <img src="{{ asset('plataforma/logo.png') }}" alt="{{ $brand }}" width="360" height="113">
            @else
                <span class="pg-brand__txt">{{ $brand }}</span><span class="pg-brand__star" aria-hidden="true">✦</span>
            @endif
        </a>
        <nav class="pg-nav" id="menu" aria-label="Principal">
            <a href="#recursos">Recursos</a>
            <a href="#conteudo-protegido">Conteúdo protegido</a>
            <a href="#como-funciona">Como funciona</a>
            @if ($plans->isNotEmpty())<a href="#planos">Planos</a>@endif
            <a href="#perguntas">Perguntas</a>
            <a href="{{ $directoryUrl }}">Anúncios</a>
            <a href="{{ $signup }}" class="pg-btn pg-btn--gold pg-btn--sm pg-nav__cta">Quero ser profissional</a>
        </nav>
        <button type="button" class="pg-burger" data-burger aria-expanded="false" aria-controls="menu" aria-label="Abrir menu"><span></span><span></span><span></span></button>
    </div>
</header>

<main id="conteudo">

@include('platform.home.hero')

{{-- ── Faixa em movimento ─────────────────────────────────── --}}
<div class="pg-marquee" aria-hidden="true">
    <div class="pg-marquee__track">
        @for ($i = 0; $i < 2; $i++)
            @foreach (['Agenda online', 'Pix e cartão', 'WhatsApp automático', 'Planos VIP', 'Pacotes de créditos', 'Conteúdo protegido', 'Site com a sua marca', 'Anúncios'] as $word)
                <span>{{ $word }}</span><i>✦</i>
            @endforeach
        @endfor
    </div>
</div>

@include('platform.home.pains')

@php
    $icons = [
        'gift' => '<rect x="3.5" y="9" width="17" height="11" rx="2"/><path d="M12 9v11M3.5 13h17M12 9c-1-3.5-5-4-5-1.5C7 9 12 9 12 9zm0 0c1-3.5 5-4 5-1.5C17 9 12 9 12 9z"/>',
        'crown' => '<path d="M4 8l3.5 4L12 6l4.5 6L20 8l-1.5 10h-13L4 8z"/><path d="M6 21h12"/>',
        'shield' => '<path d="M12 3.5l7 2.8v5.2c0 4.3-2.9 7.5-7 9-4.1-1.5-7-4.7-7-9V6.3l7-2.8z"/><path d="M9 12l2.2 2.2L15.5 10"/>',
        'drop' => '<path d="M12 3.5s6 6.2 6 10.5a6 6 0 0 1-12 0c0-4.3 6-10.5 6-10.5z"/><path d="M9.5 14.5a2.7 2.7 0 0 0 2 2.3"/>',
        'lock' => '<rect x="5" y="10.5" width="14" height="10" rx="3"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/><circle cx="12" cy="15.5" r="1.2"/>',
        'eye' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/>',
    ];
    $svg = fn (string $n): string => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$icons[$n].'</svg>';
@endphp

@include('platform.home.solutions')

{{-- ── 4. Conteúdo protegido (palco + painel de controle) ─── --}}
<section class="pg-sec pg-sec--dark pg-vault" id="conteudo-protegido">
    <div class="pg-wrap pg-vault__in">
        <div class="pg-vault__stage" data-reveal>
            <div class="pg-phone" aria-hidden="true">
                <img src="{{ asset('plataforma/img/protegido.webp') }}" alt="" width="1400" height="1082" loading="lazy">
                <span class="pg-phone__mark">{{ $brand }} · exemplo · {{ $brand }} · exemplo · {{ $brand }}</span>
                <div class="pg-phone__top"><span>{!! $svg('lock') !!} Link expira em</span><time data-countdown="1788">29:48</time></div>
                <div class="pg-phone__bottom"><span class="pg-badge">{!! $svg('crown') !!} VIP desbloqueado</span><span class="pg-badge pg-badge--ghost">{!! $svg('drop') !!} Marca d’água</span></div>
            </div>
            <span class="pg-orb" aria-hidden="true"></span>
        </div>

        <div class="pg-vault__copy">
            <span class="pg-kicker">Conteúdo exclusivo</span>
            <h2 class="pg-h2 pg-h2--lg">Seu conteúdo. <em class="pg-gold">Suas regras. Seu lucro.</em></h2>
            <p class="pg-sub">Venda fotos, vídeos e packs direto no seu site, sem intermediário e sem algoritmo decidindo quem vê.</p>

            <div class="pg-tabs" data-tabs>
                <div class="pg-tabs__bar" role="tablist" aria-label="Níveis de acesso">
                    <button type="button" role="tab" aria-selected="true" data-tab="0">Grátis</button>
                    <button type="button" role="tab" aria-selected="false" data-tab="1">Venda por pack</button>
                    <button type="button" role="tab" aria-selected="false" data-tab="2">Assinatura VIP</button>
                </div>
                <div class="pg-tabs__panel" role="tabpanel" data-panel="0">
                    <h3>{!! $svg('eye') !!} Aberto, mas com maioridade confirmada</h3>
                    <p>Pack gratuito para atrair seguidores. Antes de mostrar qualquer pack, o visitante confirma a maioridade e aceita os termos, com registro.</p>
                </div>
                <div class="pg-tabs__panel" role="tabpanel" data-panel="1">
                    <h3>{!! $svg('gift') !!} Venda por pack</h3>
                    <p>Cada pack de fotos ou vídeos vira um produto no seu site. A cliente escolhe, paga com Pix ou cartão e o acesso é liberado na hora. Você publica, ela compra, você recebe.</p>
                </div>
                <div class="pg-tabs__panel" role="tabpanel" data-panel="2">
                    <h3>{!! $svg('crown') !!} Assinatura VIP mensal</h3>
                    <p>A assinante paga todo mês e desbloqueia sozinha cada pack VIP que você publicar. Renda previsível, com aviso de renovação 7 dias antes de vencer e acesso revogado assim que o VIP expira, sem brecha.</p>
                </div>
            </div>

            <ul class="pg-guards">
                @foreach ([
                    ['shield', 'Links que expiram', 'A mídia é servida por links assinados que vencem em 30 minutos. Não existe endereço permanente para copiar e repassar.'],
                    ['drop', 'Marca d’água nas imagens', 'Gerada no servidor, com o original intacto. Se circular, a marca mostra a origem.'],
                    ['lock', 'Quem vê o quê, você decide', 'Grátis, só de quem comprou ou só de assinantes VIP. Liberado na hora do pagamento.'],
                    ['eye', 'Verificação de idade', 'O visitante confirma a maioridade e aceita os termos, com registro.'],
                ] as [$icon, $title, $text])
                    <li><span class="pg-ico pg-ico--sm" aria-hidden="true">{!! $svg($icon) !!}</span><div><h3>{{ $title }}</h3><p>{{ $text }}</p></div></li>
                @endforeach
            </ul>

            <p class="pg-note"><b>Pagamento 100% direto na sua conta.</b> Pix ou cartão, sem intermediário retendo o seu dinheiro e sem comissão da plataforma sobre as vendas de conteúdo.</p>
            <p class="pg-honest">Nenhuma proteção impede 100% uma captura de tela, e nós não prometemos isso. O que fazemos é tornar a cópia difícil e rastreável.</p>
        </div>
    </div>
</section>

{{-- ── Colagem ────────────────────────────────────────────── --}}
<section class="pg-collage" aria-label="Feita para quem vive do próprio trabalho">
    <div class="pg-wrap">
        <h2 class="pg-mega" data-reveal>Seu ritmo.<br><em class="pg-wine">Sua imagem.</em><br>Seu dinheiro.</h2>
        <div class="pg-collage__grid">
            <figure class="pg-c1" data-reveal data-parallax="-30"><img src="{{ asset('plataforma/img/sorriso.webp') }}" alt="" width="1400" height="933" loading="lazy"><figcaption><b>Você manda na agenda</b><span>Horários, preços e regras do seu jeito.</span></figcaption></figure>
            <figure class="pg-c2" data-reveal data-parallax="40"><img src="{{ asset('plataforma/img/quarto.webp') }}" alt="" width="1400" height="933" loading="lazy"><figcaption><b>Privacidade de verdade</b><span>Conteúdo protegido e clientes sob o seu controle.</span></figcaption></figure>
            <svg class="pg-seal" viewBox="0 0 120 120" aria-hidden="true"><defs><path id="seal" d="M60,60 m-44,0 a44,44 0 1,1 88,0 a44,44 0 1,1 -88,0"/></defs><circle cx="60" cy="60" r="58"/><g class="pg-seal__ring"><text><textPath href="#seal">Sem comissão ✦ Sem fidelidade ✦ Sem comissão ✦ </textPath></text></g><text x="60" y="70" text-anchor="middle" class="pg-seal__n">0%</text></svg>
            <p class="pg-collage__text" data-reveal>Chega de depender de intermediário para ser vista. Aqui a marca é sua e quem decide é você.</p>
        </div>
    </div>
</section>

{{-- ── 5. Antes e depois (alternador) ─────────────────────── --}}
<section class="pg-sec pg-sec--cream pg-sec--tight" id="transformacao">
    <div class="pg-wrap">
        <div class="pg-switch" data-switch data-state="after">
            <div class="pg-switch__head" data-reveal>
                <span class="pg-kicker pg-kicker--wine">A virada</span>
                <h2 class="pg-h2 pg-h2--lg">O antes e o depois de quem organiza o negócio</h2>
                <div class="pg-seg" role="group" aria-label="Alternar">
                    <button type="button" data-set="before" aria-pressed="false">Antes</button>
                    <button type="button" data-set="after" aria-pressed="true">Depois</button>
                    <span class="pg-seg__thumb" aria-hidden="true"></span>
                </div>
            </div>
            <div class="pg-switch__body" data-reveal>
                <ul class="pg-switch__list pg-switch__list--before">
                    <li>Agenda no caderno ou no WhatsApp fixado</li>
                    <li>Clientes marcam e não aparecem, sem lembrete</li>
                    <li>Cobrança por transferência manual, sem comprovação</li>
                    <li>Conteúdo exclusivo circulando em grupos</li>
                    <li>Cada mês começa do zero, sem receita previsível</li>
                    <li>Sem saber quanto faturou no mês passado</li>
                </ul>
                <ul class="pg-switch__list pg-switch__list--after">
                    <li>Agenda online com calendário visual e horários automáticos</li>
                    <li>Lembretes no WhatsApp com pedido de confirmação</li>
                    <li>Pix e cartão integrados, dinheiro direto na sua conta</li>
                    <li>Conteúdo com link que expira e marca d’água</li>
                    <li>Planos VIP e pacotes gerando renda recorrente</li>
                    <li>Relatórios mostrando de onde vem cada real</li>
                </ul>
            </div>
        </div>
    </div>
</section>

{{-- ── 6. Como começar (linha do tempo) ───────────────────── --}}
<section class="pg-sec pg-sec--dark pg-mesh" id="como-funciona">
    <div class="pg-wrap">
        <header class="pg-head pg-head--light" data-reveal>
            <span class="pg-kicker">Como funciona</span>
            <h2 class="pg-h2 pg-h2--lg">Começar é <em class="pg-gold">ridiculamente simples</em></h2>
        </header>
        <ol class="pg-timeline">
            @foreach ([
                ['Crie a sua conta', 'Escolha o plano, escolha o seu endereço e pronto: o painel é liberado. Cadastre serviços, horários e valores em minutos.'],
                ['Conecte o WhatsApp e o Asaas', 'Leia o QR code para ligar os avisos e cole a sua chave Asaas para receber Pix e cartão direto na sua conta.'],
                ['Divulgue e comece a faturar', 'Mande o link para as clientes, publique o seu anúncio e deixe o sistema agendar, cobrar e lembrar por você.'],
            ] as $i => [$title, $text])
                <li data-reveal><span class="pg-timeline__n">{{ $i + 1 }}</span><h3>{{ $title }}</h3><p>{{ $text }}</p></li>
            @endforeach
        </ol>
        <p class="pg-center" data-reveal><a class="pg-btn pg-btn--gold pg-btn--lg" href="{{ $signup }}">Quero começar agora <span aria-hidden="true">→</span></a></p>
    </div>
</section>

{{-- ── 7. Planos ──────────────────────────────────────────── --}}
@if ($plans->isNotEmpty())
    <section class="pg-sec pg-sec--cream" id="planos">
        <div class="pg-wrap">
            <header class="pg-head" data-reveal>
                <span class="pg-kicker pg-kicker--wine">Planos</span>
                <h2 class="pg-h2">Um preço claro. <em class="pg-wine">Nenhuma comissão.</em></h2>
                <p class="pg-sub pg-sub--dark">Você paga a mensalidade da plataforma. Tudo o que vender fica com você, do primeiro ao último real.</p>
            </header>

            <div class="pg-plans">
                @foreach ($plans as $plan)
                    @php($featured = $plans->count() > 2 && $loop->index === 1)
                    <article @class(['pg-plan', 'is-featured' => $featured]) data-reveal>
                        @if ($featured)<span class="pg-plan__badge">Mais escolhido</span>@endif
                        <h3>{{ $plan->name }}</h3>
                        @if ($plan->description)<p class="pg-plan__desc">{{ $plan->description }}</p>@endif
                        <p class="pg-plan__price">{{ Money::brl($plan->monthly_price_cents) }}<small>/mês</small></p>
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
                        <a href="{{ route('platform.signup', ['plano' => $plan->id]) }}" @class(['pg-btn', 'pg-btn--gold' => $featured, 'pg-btn--wine' => ! $featured, 'pg-btn--block'])>Assinar {{ $plan->name }}</a>
                    </article>
                @endforeach
            </div>
            <p class="pg-fine" data-reveal>Sem fidelidade: você cancela quando quiser e continua usando até o fim do período já pago. Para receber Pix e cartão você usa uma conta Asaas gratuita, em seu nome.</p>
        </div>
    </section>
@endif

@include('platform.home.why')

@if ($testimonials !== [])
    <section class="pg-sec pg-sec--cream">
        <div class="pg-wrap">
            <header class="pg-head" data-reveal><span class="pg-rule"></span><h2 class="pg-h2">Quem organizou o negócio parou de correr atrás de cliente</h2></header>
            <div class="pg-grid2">
                @foreach ($testimonials as $t)
                    <figure class="pg-quote" data-reveal>
                        <blockquote>{{ $t['text'] ?? '' }}</blockquote>
                        <figcaption><b>{{ $t['name'] ?? '' }}</b> {{ $t['role'] ?? '' }}</figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>
@endif

{{-- ── 9. Perguntas ───────────────────────────────────────── --}}
<section class="pg-sec pg-sec--cream" id="perguntas">
    <div class="pg-wrap pg-faq2">
        <header class="pg-faq2__lead" data-reveal>
            <span class="pg-kicker pg-kicker--wine">Perguntas frequentes</span>
            <h2 class="pg-h2 pg-h2--lg">Antes de começar, <em class="pg-wine">tire as suas dúvidas</em></h2>
            <p class="pg-sub pg-sub--dark">Respostas diretas sobre dinheiro, contrato e proteção do seu conteúdo.</p>
            <a class="pg-btn pg-btn--wine" href="{{ $signup }}">Criar minha conta</a>
        </header>
        <div class="pg-faq" data-reveal>
            @foreach ([
                ['Vocês ficam com uma parte das minhas vendas?', 'Não. A plataforma não cobra comissão. O dinheiro de agendamentos, pacotes, VIP e conteúdo cai direto na sua conta Asaas. Você paga só a mensalidade do plano.'],
                ['Preciso ter uma conta Asaas?', 'Sim, para receber Pix e cartão. A conta é gratuita, fica em seu nome e você a conecta ao painel colando a sua chave. Assim o dinheiro nunca passa por nós.'],
                ['Tem fidelidade ou multa para cancelar?', 'Não. Você cancela quando quiser, direto no painel, e continua usando até o fim do período que já pagou.'],
                ['Posso usar o meu próprio domínio?', 'Pode. O domínio próprio (como www.seunome.com.br) é um serviço extra com valor mensal, incluso em alguns planos. O certificado de segurança já vem junto e a plataforma confere se o nome está livre.'],
                ['Como funciona o WhatsApp?', 'Você conecta o seu número lendo um QR code. As mensagens saem pelo seu próprio WhatsApp, só para clientes que aceitaram receber, e cada mensagem traz um jeito de parar de receber.'],
                ['Meu conteúdo exclusivo fica seguro?', 'Fica protegido: links que expiram em 30 minutos, marca d’água nas imagens e acesso por nível (grátis, compra ou VIP). Nenhuma proteção impede 100% uma captura de tela, mas a marca d’água identifica a origem.'],
                ['E os dados das minhas clientes?', 'Ficam no seu painel, isolados das demais profissionais. A plataforma segue a LGPD: a cliente pode pedir os próprios dados ou a exclusão, e você tem os relatórios para isso.'],
                ['Funciona no celular?', 'Sim. O painel e o seu site funcionam bem no celular, para você e para as suas clientes.'],
            ] as [$q, $a])
                <details class="pg-q">
                    <summary>{{ $q }}</summary>
                    <p>{{ $a }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

{{-- ── 10. Convite final ──────────────────────────────────── --}}
<section class="pg-final">
    <div class="pg-wrap pg-final__in" data-reveal>
        <span class="pg-kicker">Comece hoje</span>
        <h2 class="pg-h2 pg-h2--xl">Sua próxima cliente <em class="pg-gold">não vai esperar.</em></h2>
        <p class="pg-lead pg-lead--center">Enquanto você pensa, outras profissionais já estão automatizando, fidelizando e faturando mais. A pergunta não é se vale a pena, e sim quanto tempo você vai demorar para começar.</p>
        <p><a class="pg-btn pg-btn--gold pg-btn--lg" href="{{ $signup }}">Quero começar agora <span aria-hidden="true">→</span></a></p>
        <p class="pg-fine pg-fine--light">Sem comissão sobre as vendas. Sem fidelidade. Cancele quando quiser.</p>
    </div>
</section>
</main>

<footer class="pg-footer">
    <div class="pg-wrap pg-footer__in">
        <div>
            @if ($hasLogo)
                <span class="pg-brand"><img src="{{ asset('plataforma/logo.png') }}" alt="{{ $brand }}" width="360" height="113" loading="lazy"></span>
            @else
                <span class="pg-brand__txt pg-brand__txt--sm">{{ $brand }}</span>
            @endif
            <p>Agenda, pagamentos, conteúdo e site para profissionais autônomas.</p>
        </div>
        <nav aria-label="Rodapé">
            <a href="#recursos">Recursos</a>
            @if ($plans->isNotEmpty())<a href="#planos">Planos</a>@endif
            <a href="#perguntas">Perguntas</a>
            <a href="{{ $directoryUrl }}">Anúncios</a>
            <a href="{{ $signup }}">Quero ser profissional</a>
        </nav>
        <small>© {{ now()->year }} {{ $brand }}. Conteúdo destinado a maiores de 18 anos.</small>
    </div>
</footer>

{{-- Barra fixa no celular: o convite acompanha a leitura. --}}
<div class="pg-sticky" data-sticky>
    <span>Pare de perder clientes.</span>
    <a class="pg-btn pg-btn--gold pg-btn--sm" href="{{ $signup }}">Criar minha conta</a>
</div>

<script src="{{ asset('plataforma/home.js') }}?v={{ filemtime(public_path('plataforma/home.js')) }}" defer></script>
<script src="{{ asset('plataforma/cenas.js') }}?v={{ filemtime(public_path('plataforma/cenas.js')) }}" defer></script>
</body>
</html>
