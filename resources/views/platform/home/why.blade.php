{{-- Por que escolher: constelação em torno da profissional. --}}
<section class="pg-sec pg-sec--dark pg-edge ws">
    <header class="pg-head pg-head--light pg-wrap" data-reveal>
        <span class="pg-kicker">Por que escolher</span>
        <h2 class="pg-h2 pg-h2--lg">Aqui, tudo gira <em class="pg-gold">em torno de você</em></h2>
    </header>
    <div class="ws-sky pg-wrap" data-why>
        <svg class="ws-lines" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
            @foreach ([['M30 15', 'Q42 12 50 42'], ['M70 15', 'Q58 12 50 42'], ['M27 50', 'Q40 56 50 48'], ['M73 50', 'Q60 56 50 48'], ['M30 86', 'Q42 88 50 58'], ['M70 86', 'Q58 88 50 58']] as [$from, $to])
                <path d="{{ $from }} {{ $to }}" vector-effect="non-scaling-stroke"/>
            @endforeach
        </svg>
        <figure class="ws-me"><img src="{{ asset('plataforma/img/quarto.webp') }}" alt="" loading="lazy"></figure>
        @foreach ([
            ['zerocom', 'Zero comissão', 'Muitas plataformas ficam com uma parte do que você vende. Aqui a mensalidade é a única cobrança.'],
            ['url', 'Seu site, sua marca', 'Nada de perfil perdido em marketplace. É o seu endereço, com a sua identidade e o seu logo.'],
            ['cadeado', 'Conteúdo com proteção real', 'Links que expiram, marca d’água no servidor e acesso por nível. Sem promessa exagerada.'],
            ['celular', 'Funciona no celular', 'Agenda, clientes e vendas na palma da mão, de qualquer lugar.'],
            ['auto', 'Automações que vendem por você', 'Renovação do VIP, lembretes, crédito liberado após o pagamento e convite para quem sumiu.'],
            ['brasil', 'Feito para a sua realidade', 'Construído para profissionais autônomas brasileiras que precisam de resultado, não de complicação.'],
        ] as [$key, $title, $text])
            <article class="ws-it">
                <div class="ui" aria-hidden="true">@include('platform.home.screen', ['key' => $key])</div>
                <h3>{{ $title }}</h3>
                <p>{{ $text }}</p>
            </article>
        @endforeach
    </div>
</section>

