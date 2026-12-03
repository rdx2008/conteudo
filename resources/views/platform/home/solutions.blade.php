{{-- Soluções: cortinas com foto que se abrem. --}}
<section class="pg-sec pg-sec--dark pg-mesh" id="recursos">
    <header class="pg-head pg-head--light pg-wrap" data-reveal>
        <span class="pg-kicker">A solução</span>
        <h2 class="pg-h2 pg-h2--lg">Você atende. <em class="pg-gold">A plataforma cuida do resto.</em></h2>
        <p class="pg-sub">Sem instalar vários aplicativos e sem depender de ninguém. Você abre o painel e resolve.</p>
    </header>
    <div class="cx" data-curtains>
        @foreach ([
            ['semana', 'Agenda inteligente', 'Horários de trabalho, bloqueio de datas, duração por serviço e intervalo entre atendimentos. A cliente escolhe o horário livre sozinha, sem troca de mensagens.', 'sorriso', '72% 40%'],
            ['pix', 'Pagamento direto na sua conta', 'Pix e cartão integrados com a sua conta Asaas. O dinheiro não passa por intermediário e a plataforma não cobra comissão sobre as vendas.', 'vermelho', '85% 50%'],
            ['lembrete', 'WhatsApp automático', 'Confirmação, lembrete com pedido de presença e aviso de cancelamento saem pelo seu número. Você conecta lendo um QR code, e as faltas diminuem.', 'retrato', '50% 25%', '50% 25%', true],
            ['pacote', 'Pacotes de créditos', 'Venda pacotes de horas antecipadamente. O crédito entra na carteira da cliente e ela agenda direto no site. Dinheiro na conta antes do atendimento.', 'pelucia', '60% 50%'],
            ['vip', 'Planos VIP', 'Assinaturas com acesso privilegiado, créditos e conteúdo especial. O sistema renova, avisa 7 dias antes de vencer e gerencia tudo.', 'mascara', '45% 50%', '0% 50%'],
            ['ficha', 'Ficha completa da cliente', 'Contato, preferências, observações e histórico de todos os atendimentos. Você conhece a cliente como ninguém, e ela percebe.', 'quarto', '22% 40%', '12% 40%', true],
            ['site', 'Site, link na bio e domínio próprio', 'Um site com a sua marca, página de links para o Instagram, encurtador e, se quiser, o seu próprio endereço (www.seunome.com.br).', 'neon', '40% 75%'],
            ['mes', 'Relatórios que mostram o dinheiro', 'Faturamento por período, clientes que mais agendam, taxa de ocupação e de onde vem cada real. Decisão com número, não com achismo.', 'protegido', '50% 30%'],
            ['diretorio', 'Seja encontrada nos anúncios', 'Seu anúncio por cidade e bairro, com fotos, valores, avaliações de clientes atendidas e botão de WhatsApp. Há destaque pago e selo de verificada.', 'rosa', '42% 50%', '0% 50%'],
        ] as $item)
            @php([$key, $title, $text, $photo, $pos] = $item)
            <article @class(['cx-p', 'is-on' => $loop->first])>
                <img @class(['is-flip' => $item[6] ?? false]) src="{{ asset("plataforma/img/{$photo}.webp") }}" alt="" loading="lazy" style="--p: {{ $pos }}; --o: {{ $item[5] ?? $pos }}">
                <h3><button type="button" aria-expanded="{{ $loop->first ? 'true' : 'false' }}" aria-controls="cx-{{ $loop->index }}"><i aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }}</i><span>{{ $title }}</span></button></h3>
                <div class="cx-in" id="cx-{{ $loop->index }}">
                    <p class="cx-t" aria-hidden="true">{{ $title }}</p>
                    <p>{{ $text }}</p>
                    <div class="ui cx-ui" aria-hidden="true">@include('platform.home.screen', ['key' => $key])</div>
                </div>
            </article>
        @endforeach
    </div>
    <p class="pg-more pg-wrap" data-reveal>E mais: vídeo chamada com cobrança por minuto, lista de espera, campanhas de reativação, programa de indicação e relatórios para a contadora.</p>
</section>

