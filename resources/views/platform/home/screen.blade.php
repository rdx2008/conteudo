{{-- Telas de exemplo usadas na home (só ilustração, com dados fictícios). --}}
@switch($key)
    @case('agenda')
        <div class="ui-top"><b>Agenda de hoje</b><small>exemplo</small></div>
        <div class="ui-row"><span>Relaxante<small>10:00 · Marina</small></span><em>Confirmado</em></div>
        <div class="ui-row"><span>Pedras quentes<small>13:30 · Juliana</small></span><em>Pago</em></div>
        <div class="ui-row"><span>Drenagem<small>16:00 · Fernanda</small></span><em class="wait">Aguardando</em></div>
        @break
    @case('novo')
        <div class="ui-top"><b>Novo agendamento</b><small>agora</small></div>
        <div class="ui-who"><i>C</i><div><b>Carla M.</b><small>agendou pelo seu site</small></div></div>
        <div class="ui-row"><span>Amanhã, 15h<small>Relaxante · 1h</small></span><em>Reservado</em></div>
        @break
    @case('pix')
        <div class="ui-top"><b>Recebido hoje</b><small>exemplo</small></div>
        <div class="ui-big">R$ 440,00</div>
        <div class="ui-row"><span>Marina C.<small>Pix</small></span><em>+ R$ 180,00</em></div>
        <div class="ui-row"><span>Juliana R.<small>Cartão</small></span><em>+ R$ 260,00</em></div>
        <div class="ui-row"><span>Comissão</span><em>R$ 0,00</em></div>
        @break
    @case('lembrete')
        <div class="ui-top"><b>WhatsApp</b><small>do seu número</small></div>
        <div class="ui-chat"><p>Oi, Marina! Confirma o seu horário amanhã às 15h?</p><p class="me">Confirmo ✓</p><p>Perfeito, até lá.</p></div>
        @break
    @case('site')
        <div class="ui-url">www.<b>seunome</b>.com.br</div>
        <div class="ui-ph"><img src="{{ asset('plataforma/img/rosa.webp') }}" alt="" loading="lazy"></div>
        <div class="ui-link">Agendar horário</div>
        <div class="ui-link">Conteúdo exclusivo</div>
        @break
    @case('mes')
        <div class="ui-top"><b>Recebido no mês</b><small>exemplo</small></div>
        <div class="ui-big">R$ 8.420</div>
        <div class="ui-bars">@foreach ([38, 52, 45, 66, 74, 98] as $h)<i style="height: {{ $h }}%"></i>@endforeach</div>
        <div class="ui-row"><span>Comissão descontada</span><em>R$ 0,00</em></div>
        @break
    @case('semana')
        <div class="ui-top"><b>Sua semana</b><small>exemplo</small></div>
        <div class="ui-week">
            @foreach (['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'] as $day)<small>{{ $day }}</small>@endforeach
            @foreach (str_split('011010100110101n01010100') as $slot)<i @class(['on' => $slot === '1', 'new' => $slot === 'n'])></i>@endforeach
        </div>
        <div class="ui-row"><span>Qui, 15h<small>Marina C. agendou sozinha</small></span><em>novo</em></div>
        @break
    @case('pacote')
        <div class="ui-top"><b>Pacote de 5 horas</b><small>já pago</small></div>
        <div class="ui-dots"><i>1h</i><i>1h</i><i>1h</i><i class="off">1h</i><i class="off">1h</i></div>
        <div class="ui-row"><span>Saldo na carteira</span><em>3 horas</em></div>
        @break
    @case('vip')
        <div class="ui-vip"><b>VIP</b><span>Juliana R.<br>Acesso ativo</span></div>
        <div class="ui-row"><span>Renovação<small>aviso 7 dias antes</small></span><em>em dia</em></div>
        @break
    @case('ficha')
        <div class="ui-who"><i>M</i><div><b>Marina C.</b><small>8 atendimentos</small></div></div>
        <div class="ui-chips"><span>Prefere à tarde</span><span>Música baixa</span><span>VIP</span></div>
        <div class="ui-row"><span>Relaxante · 1h<small>último atendimento</small></span></div>
        <div class="ui-row"><span>Observações<small>Gosta de chá ao chegar</small></span></div>
        @break
    @case('diretorio')
        <div class="ui-ph ui-ph--lg"><img src="{{ asset('plataforma/img/sorriso.webp') }}" alt="" loading="lazy"><span>✓ Verificada</span></div>
        <div class="ui-top"><b>Carla M.</b><small>Moema, São Paulo</small></div>
        <div class="ui-wa">Chamar no WhatsApp</div>
        @break

    {{-- Situações: o problema acontecendo --}}
    @case('semresposta')
        <div class="ui-chat"><p>Oi! Tem horário hoje à tarde? <small>14:02</small></p><p>Oii? <small>14:37</small></p><p class="me">Oi, linda! Tenho sim 16h <small>17:50</small></p><p>Já marquei com outra, obrigada <small>17:51</small></p></div>
        @break
    @case('caderno')
        <div class="ui-note"><p><s>10h Marina</s></p><p>10h30 Ju (ou 11h?)</p><p><s>14h Carla</s> remarcou p/ qdo?</p><p>15h Fê + 15h Bia ???</p><p>ligar p/ alguém, quem era</p></div>
        @break
    @case('falta')
        <div class="ui-row"><span>16:00 · Cliente<small>não apareceu</small></span><em class="bad">R$ 0,00</em></div>
        <div class="ui-row"><span>18:00 · Cliente<small>cancelou em cima da hora</small></span><em class="bad">R$ 0,00</em></div>
        <div class="ui-row"><span>Pacote da Ju<small>usou 3 ou 4 horas?</small></span><em class="bad">?</em></div>
        @break
    @case('zero')
        <div class="ui-top"><b>Todo dia 1º</b></div>
        <div class="ui-big">R$ 0,00</div>
        <div class="ui-bars ui-bars--bad">@foreach ([70, 6, 62, 5, 54, 4] as $h)<i style="height: {{ $h }}%"></i>@endforeach</div>
        @break
    @case('vazou')
        <div class="ui-ph ui-ph--leak"><img src="{{ asset('plataforma/img/protegido.webp') }}" alt="" loading="lazy"></div>
        <div class="ui-row"><span>Encaminhada muitas vezes<small>em grupos que você nem conhece</small></span></div>
        @break
    @case('apps')
        <div class="ui-apps">@foreach (['Agenda', 'Planilha', 'Banco', 'Notas', 'Conversas', 'Galeria'] as $app)<span>{{ $app }}</span>@endforeach</div>
        @break

    {{-- Por que escolher --}}
    @case('zerocom')
        <div class="ui-zero">0%</div>
        @break
    @case('url')
        <div class="ui-url">www.<b>seunome</b>.com.br</div>
        @break
    @case('cadeado')
        <div class="ui-row"><span>Link protegido</span><em>expira em 30 min</em></div>
        @break
    @case('celular')
        <div class="ui-tabs"><span class="on">Agenda</span><span>Clientes</span><span>Vendas</span></div>
        @break
    @case('auto')
        <div class="ui-row"><span>Pagamento confirmado</span><em>crédito liberado</em></div>
        @break
    @case('brasil')
        <div class="ui-chips"><span>Pix</span><span>WhatsApp</span><span>LGPD</span><span>Em português</span></div>
        @break
@endswitch
