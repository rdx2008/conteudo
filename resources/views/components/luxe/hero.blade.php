{{--
| Hero dos sites Luxe: vídeo de fundo (desligado no celular, que usa a
| imagem), véu com desfoque no topo e na base e conteúdo por cima.
| Os botões vão no slot.
--}}
@props(['image', 'title', 'video' => null, 'eyebrow' => null, 'highlight' => null, 'lead' => null, 'next' => 'conteudo'])

<section class="lx-hero" style="--hero-img: url('{{ $image }}')" aria-label="{{ __('Apresentação') }}">
    @if ($video)
        <video class="lx-hero-video" autoplay loop muted playsinline preload="metadata" poster="{{ $image }}" aria-hidden="true">
            <source src="{{ $video }}" type="video/mp4">
        </video>
    @endif

    <div class="lx-hero-overlay"></div>

    <div class="lx-hero-content">
        @if ($eyebrow)
            <span class="lx-eyebrow">{{ $eyebrow }}</span>
        @endif
        <h1>{{ $title }}@if ($highlight)<br><span class="lx-shine">{{ $highlight }}</span>@endif</h1>
        @if ($lead)
            <p class="lead">{{ $lead }}</p>
        @endif
        <div class="lx-actions">{{ $slot }}</div>
    </div>

    <a href="#{{ $next }}" class="lx-scroll">{{ __('Descubra') }}</a>
</section>
