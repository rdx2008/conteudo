{{-- Abertura: um dia com a plataforma. As cenas trocam sozinhas. --}}
@php
    $scenes = [
        ['08:00', 'Você ainda nem levantou e a agenda já encheu.', 'agenda', 'retrato', '#4a1f28', '50% 30%'],
        ['10:20', 'Um horário novo entrou sem você responder ninguém.', 'novo', 'sorriso', '#5a2f1c', '72% 40%'],
        ['13:30', 'O Pix caiu na sua conta antes do atendimento.', 'pix', 'quarto', '#66461c', '22% 40%'],
        ['15:00', 'O lembrete saiu sozinho, do seu WhatsApp.', 'lembrete', 'rosa', '#5b2a22', '46% 50%'],
        ['19:10', 'O seu site vende enquanto você se arruma.', 'site', 'mascara', '#3d1020', '48% 50%'],
        ['23:45', 'Você dorme sabendo quanto ganhou.', 'mes', 'neon', '#1d1230', '35% 70%'],
    ];
@endphp
<section class="pg-hero hs" data-rotate="4800" style="--sky: {{ $scenes[0][4] }}; --t: 480">
    <div class="hs-sky" aria-hidden="true"></div>
    <div class="pg-wrap hs-in">
        <div class="hs-copy">
            <span class="pg-pill"><i aria-hidden="true"></i> Plataforma completa para profissionais autônomas</span>
            <h1 class="pg-h1">Pare de perder clientes. <em class="pg-gold">Comece a faturar de verdade.</em></h1>
            <div class="hs-scenes">
                @foreach ($scenes as [$time, $phrase, , , $sky])
                    <p @class(['is-on' => $loop->first]) data-item data-sky="{{ $sky }}" data-min="{{ (int) substr($time, 0, 2) * 60 + (int) substr($time, 3) }}"><time>{{ $time }}</time><span>{{ $phrase }}</span></p>
                @endforeach
            </div>
            <p class="pg-lead">Agenda online, Pix e cartão direto na <strong>sua</strong> conta, lembretes no WhatsApp e site com a sua marca. Tudo em um único painel, <strong>sem comissão</strong> sobre as suas vendas.</p>
            <div class="pg-cta">
                <a class="pg-btn pg-btn--gold pg-btn--lg" href="{{ $signup }}">Criar minha conta <span aria-hidden="true">→</span></a>
                <a class="pg-btn pg-btn--ghost pg-btn--lg" href="#como-funciona">Ver como funciona</a>
            </div>
            <ul class="pg-checks" aria-label="Vantagens">
                <li>Sem fidelidade: cancele quando quiser</li>
                <li>Pronta para usar em minutos</li>
            </ul>
        </div>

        <div class="hs-stage">
            <div class="hs-art" aria-hidden="true">
                <svg class="hs-ring" viewBox="0 0 700 700">
                    <circle cx="350" cy="350" r="335"/>
                    <circle class="hs-arc" cx="350" cy="350" r="335" pathLength="1440" transform="rotate(-90 350 350)"/>
                    @foreach ($scenes as [$time])
                        @php($angle = deg2rad(((int) substr($time, 0, 2) * 60 + (int) substr($time, 3)) / 4 - 90))
                        <circle class="hs-tick" data-item cx="{{ round(350 + 335 * cos($angle), 1) }}" cy="{{ round(350 + 335 * sin($angle), 1) }}" r="9"/>
                    @endforeach
                </svg>
                <div class="hs-photos">
                    @foreach ($scenes as [, , , $photo, , $pos])
                        <img @class(['is-on' => $loop->first]) data-item src="{{ asset("plataforma/img/{$photo}.webp") }}" alt="" style="object-position: {{ $pos }}" {!! $loop->first ? 'fetchpriority="high"' : 'loading="lazy"' !!}>
                    @endforeach
                </div>
                <div class="hs-phone">
                    @foreach ($scenes as [$time, , $key])
                        <div @class(['hs-screen', 'is-on' => $loop->first]) data-item>
                            <p class="hs-clock">{{ $time }}</p>
                            <div class="ui">@include('platform.home.screen', ['key' => $key])</div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="rt-ctl" data-controls>
                @foreach ($scenes as [$time, $phrase])
                    <button type="button" data-go="{{ $loop->index }}" aria-label="{{ $time }}: {{ $phrase }}" @if ($loop->first) aria-current="true" @endif></button>
                @endforeach
                <button type="button" class="rt-pause" data-pause aria-pressed="false" aria-label="Pausar a troca automática"></button>
            </div>
        </div>
    </div>

    <div class="pg-wrap">
        <dl class="pg-stats">
            <div class="pg-stat"><dt>0%</dt><dd><b>Comissão</b>Todo o dinheiro das vendas cai na sua conta</dd></div>
            <div class="pg-stat"><dt>24h</dt><dd><b>Vendendo</b>O site agenda e vende enquanto você descansa</dd></div>
            <div class="pg-stat"><dt>1</dt><dd><b>Painel</b>Agenda, clientes, vendas e relatórios juntos</dd></div>
            <div class="pg-stat"><dt>100%</dt><dd><b>Autônoma</b>Você no controle do seu negócio e da sua marca</dd></div>
        </dl>
    </div>
</section>

