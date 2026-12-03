{{-- Situações: palco 3D. Cada cartão mostra o problema acontecendo. --}}
<section class="pg-sec ps" data-rotate="5200" data-stage>
    <header class="pg-head pg-wrap" data-reveal>
        <span class="pg-kicker pg-kicker--wine">Sem rodeio</span>
        <h2 class="pg-h2 pg-h2--lg">Reconhece alguma dessas <em class="pg-wine">situações?</em></h2>
    </header>
    @php
        $pains = [
            ['semresposta', 'Clientes somem', 'Você demora para responder no WhatsApp e, quando responde, já marcaram com outra.'],
            ['caderno', 'Agenda bagunçada', 'Horários perdidos, encaixes que não encaixam, datas no caderninho ou na mensagem fixada.'],
            ['falta', 'Dinheiro escapando', 'Cliente marca e não aparece, pacote vendido no boca a boca sem controle de créditos.'],
            ['zero', 'Sem recorrência', 'Todo mês começa do zero, sem clientes fiéis nem renda previsível.'],
            ['vazou', 'Conteúdo vazando', 'Fotos e vídeos exclusivos sem proteção e sem controle de quem vê o quê.'],
            ['apps', 'Ferramentas espalhadas', 'Um app para agenda, outro para pagamento, planilha para clientes, e nada conversa com nada.'],
        ];
    @endphp
    <div class="ps-stage">
        @foreach ($pains as [$key, $title, $text])
            <article class="ps-card" data-item>
                <div class="ui ui--light" aria-hidden="true">@include('platform.home.screen', ['key' => $key])</div>
                <h3>{{ $title }}</h3>
                <p>{{ $text }}</p>
            </article>
        @endforeach
    </div>
    <div class="ps-dock pg-wrap" data-controls>
        @foreach ($pains as [, $title])
            <button type="button" data-go="{{ $loop->index }}" @if ($loop->first) aria-current="true" @endif>{{ $title }}</button>
        @endforeach
        <button type="button" class="rt-pause" data-pause aria-pressed="false" aria-label="Pausar a troca automática"></button>
    </div>
    <p class="ps-bridge" data-reveal>E se existisse um lugar que resolve tudo isso? <a class="pg-link" href="#recursos">Ver a solução <span aria-hidden="true">↓</span></a></p>
</section>

