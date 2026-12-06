{{--
    Verificação de maior idade: a página abre com fotos e vídeos borrados e
    este popup no centro. Depois da selfie (analisada no celular) a página
    recarrega sem o blur. Incluído logo depois do <body> nos layouts públicos.
--}}
@php
    $en = \App\Http\Middleware\SetPublicLocale::current() === 'en';
    $strings = [
        'loading' => __('Preparando a câmera…'),
        'models' => __('Carregando a verificação (só na primeira vez)…'),
        'center' => __('Centralize o rosto no círculo, com boa luz.'),
        'hold' => __('Segure firme…'),
        'nocam' => __('Não conseguimos abrir a câmera. Permita o acesso à câmera e tente de novo.'),
        'noface' => __('Não encontramos seu rosto. Tente de frente para a câmera, com mais luz.'),
        'ok' => __('Idade confirmada. Entrando…'),
        'checking' => __('Verificando…'),
        'error' => __('Não foi possível rodar a verificação neste aparelho. Tente outro navegador.'),
    ];
@endphp
<style>
/* Enquanto a idade não é confirmada: imagens borradas e rolagem travada. */
html:has(#age-gate) { overflow: hidden; }
html:has(#age-gate) :is(img, video, picture, iframe, canvas):not(#age-gate *),
html:has(#age-gate) :is(.lx-hero, .lx-quote, .lx-bio.is-photo),
html:has(#age-gate) .hero--photo::before { filter: blur(26px) saturate(.8); }
#age-gate { position: fixed; inset: 0; z-index: 2147483000; display: grid; place-items: center; padding: 20px; background: rgba(0, 0, 0, .35); font: 400 15px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; }
#age-gate .ag-card { width: 100%; max-width: 380px; max-height: calc(100vh - 40px); overflow-y: auto; padding: 26px 22px 20px; border-radius: 20px; text-align: center; color: #f4efe6; background: #141212; border: 1px solid rgba(201, 162, 39, .35); box-shadow: 0 24px 70px rgba(0, 0, 0, .65), 0 2px 10px rgba(0, 0, 0, .4); }
#age-gate .ag-badge { width: 52px; height: 52px; margin: 0 auto 10px; display: grid; place-items: center; border-radius: 50%; border: 1px solid #c9a227; color: #c9a227; font-weight: 700; }
#age-gate h2 { margin: 0 0 6px; font: 600 1.3rem/1.25 Georgia, serif; color: #fff; }
#age-gate p { margin: 0 0 8px; color: rgba(244, 239, 230, .75); font-size: .92rem; }
#age-gate .ag-cam { position: relative; width: 200px; height: 200px; margin: 12px auto 6px; border-radius: 50%; overflow: hidden; border: 3px solid rgba(201, 162, 39, .6); background: #000; }
#age-gate .ag-cam video { width: 100%; height: 100%; object-fit: cover; transform: scaleX(-1); filter: none; }
#age-gate .ag-cam.is-ok { border-color: #2bc155; }
#age-gate .ag-status { min-height: 1.4em; margin: 6px 0 0; color: #f4efe6; font-size: .9rem; }
#age-gate .ag-btn { display: flex; align-items: center; justify-content: center; width: 100%; min-height: 50px; margin-top: 10px; border: 0; border-radius: 12px; font: 600 1rem/1.2 inherit; font-family: inherit; cursor: pointer; text-decoration: none; }
#age-gate .ag-go { background: #c9a227; color: #1a1405; }
#age-gate .ag-go[disabled] { opacity: .6; cursor: wait; }
#age-gate .ag-out { background: transparent; color: rgba(244, 239, 230, .7); border: 1px solid rgba(244, 239, 230, .2); }
#age-gate .ag-note { margin-top: 12px; font-size: .75rem; color: rgba(244, 239, 230, .5); }
#age-gate .ag-warn { padding: 10px 12px; border-radius: 10px; background: rgba(247, 43, 80, .14); color: #ff9aaa; font-weight: 600; }
#age-gate :focus-visible { outline: 3px solid #c9a227; outline-offset: 3px; }
#age-gate [hidden] { display: none !important; }
</style>
@unless ($blocked)
    @vite('resources/js/age-gate.js')
@endunless
<div id="age-gate" role="dialog" aria-modal="true" aria-labelledby="age-gate-title">
    <div class="ag-card">
        <div class="ag-badge" aria-hidden="true">18+</div>
        <h2 id="age-gate-title">{{ __('Conteúdo para maiores de 18 anos') }}</h2>

        @if ($blocked)
            <p class="ag-warn" role="alert">{{ __('Não foi possível confirmar sua idade. Tente de novo amanhã.') }}</p>
            <a class="ag-btn ag-out" href="https://www.google.com" rel="noopener">{{ __('Sair') }}</a>
        @else
            <p>{{ __('Confirme sua idade com uma selfie rápida. A foto é analisada no seu próprio celular: não é enviada nem guardada.') }}</p>

            @if ($retry)
                <p class="ag-warn" role="alert">{{ __('Não conseguimos confirmar. Última tentativa: fique de frente, com boa luz e sem óculos escuros.') }}</p>
            @endif

            <div class="ag-cam" data-cam hidden><video playsinline muted autoplay data-video></video></div>
            <p class="ag-status" aria-live="polite" data-status></p>

            <form method="POST" action="{{ $action }}" data-age-form data-models="{{ asset('build/human-models') }}/" data-min="{{ \App\Http\Middleware\AgeVerified::MIN_AGE }}" data-strings='@json($strings)'>
                @csrf
                <input type="hidden" name="back" value="{{ $back }}">
                <input type="hidden" name="result" value="" data-result>
                <input type="hidden" name="age" value="" data-age>
                <button type="button" class="ag-btn ag-go" data-start autofocus>{{ __('Verificar com selfie') }}</button>
            </form>
            <a class="ag-btn ag-out" href="https://www.google.com" rel="noopener">{{ __('Sou menor de idade, sair') }}</a>

            <noscript><p class="ag-warn">{{ __('Ative o JavaScript para fazer a verificação.') }}</p></noscript>
            <p class="ag-note">{{ __('Vale por 24 horas neste aparelho. Exigência do ECA Digital (Lei 15.211/2025).') }}</p>
        @endif
    </div>
</div>
