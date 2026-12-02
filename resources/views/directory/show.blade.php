@extends('layouts.directory')

@php
    use App\Models\DirectoryListing;
    $photos = $listing->allPhotoUrls();
    $videos = $listing->videoUrls();
    $cityName = $listing->city?->name;
    $place = collect([$listing->neighborhood?->name, $listing->city !== null ? $listing->city->name.' – '.$listing->city->state : null])->filter()->implode(', ');
    $stars = function (float $nota): string {
        $cheias = (int) round($nota);
        $out = '<span class="stars" aria-label="Nota '.e(number_format($nota, 1, ',', '')).' de 5">';
        for ($i = 1; $i <= 5; $i++) {
            $out .= '<span class="'.($i <= $cheias ? 'on' : 'off').'" aria-hidden="true">★</span>';
        }

        return $out.'</span>';
    };
    $mainPrice = $prices[0] ?? null;
    $contactUrl = $hasWhatsapp ? route('directory.whatsapp', $listing->slug) : route('directory.book', $listing->slug);
@endphp

@section('title', $listing->title.($cityName ? ' · Massagista em '.$cityName : '').' · Diretório')
@section('description', \Illuminate\Support\Str::limit($listing->tagline ?: (string) $listing->description, 160))
@section('canonical', route('directory.show', $listing->slug))

@push('head')
@foreach ($schemas as $schema)
<script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endforeach
@endpush
@if ($listing->coverUrl())
    @section('og_image', $listing->coverUrl())
@endif

@section('content')
<main id="conteudo" class="wrap">

    <nav class="crumbs" aria-label="Você está em">
        <a href="{{ route('directory.home') }}">Início</a>
        @if ($listing->city !== null)
            <span aria-hidden="true">/</span>
            <a href="{{ route('directory.city', $listing->city->slug) }}">{{ $listing->city->name }}</a>
        @endif
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ $listing->title }}</span>
    </nav>

    @if (session('success'))
        <p class="notice" role="status">{{ session('success') }}</p>
    @endif

    {{-- Galeria: 1 grande + até 4 pequenas --}}
    <section class="gallery" aria-label="Fotos">
        @for ($i = 1; $i <= 5; $i++)
            @if (isset($photos[$i - 1]))
                <button type="button" class="ph ph--{{ $i === 1 ? 'main' : 'thumb' }}" data-index="{{ $i }}" aria-label="Abrir foto {{ $i }}">
                    <img src="{{ $photos[$i - 1] }}" alt="{{ $i === 1 ? $listing->title : '' }}" @if ($i > 1) loading="lazy" @endif>
                    @if ($i === 5 && count($photos) > 5)
                        <span class="ph__more">+{{ count($photos) - 5 }} fotos</span>
                    @endif
                </button>
            @else
                <div class="ph ph--{{ $i === 1 ? 'main' : 'thumb' }}" aria-hidden="true"><span class="ph__icon"></span></div>
            @endif
        @endfor
    </section>

    <div class="layout">

        <div class="main">
            <header class="head">
                <div class="head__status">
                    @if ($listing->isBoosted())<span class="tag tag--boost">✦ Destaque</span>@endif
                    @if ($listing->isAvailableNow())<span class="dot">Disponível agora</span>@endif
                    <span class="muted">Atualizado {{ $listing->updated_at?->diffForHumans() }}</span>
                </div>
                <h1 class="name">
                    {{ $listing->title }}
                    @if ($listing->isVerified())
                        <span class="verified" title="Perfil conferido pela equipe do diretório">
                            <svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true"><path d="M10 1l2.4 1.8 3-.2.9 2.9 2.4 1.8-1 2.8 1 2.8-2.4 1.8-.9 2.9-3-.2L10 19l-2.4-1.8-3 .2-.9-2.9L1.3 12.7l1-2.8-1-2.8 2.4-1.8.9-2.9 3 .2z" fill="currentColor"/><path d="M6.5 10.2l2.3 2.3 4.7-4.7" stroke="#fff" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            <span class="sr">Verificada</span>
                        </span>
                    @endif
                </h1>
                @if ($place !== '')<p class="place">{{ $place }}</p>@endif
                @if ($listing->tagline)<p class="tagline">{{ $listing->tagline }}</p>@endif
                @if ($listing->types->isNotEmpty())
                    <div class="types">
                        @foreach ($listing->types as $type)<span>{{ $type->name }}</span>@endforeach
                    </div>
                @endif
                @if ($listing->rating_count > 0)
                    <a class="rating" href="#avaliacoes">
                        {!! $stars($listing->rating()) !!}
                        <strong>{{ number_format($listing->rating(), 1, ',', '') }}</strong>
                        <span class="muted">({{ $listing->rating_count }} {{ $listing->rating_count === 1 ? 'avaliação' : 'avaliações' }})</span>
                    </a>
                @endif
            </header>

            <div class="tabs" role="tablist" aria-label="Seções do perfil">
                <button type="button" role="tab" id="tab-sobre" aria-controls="p-sobre" aria-selected="true">Sobre</button>
                <button type="button" role="tab" id="tab-midia" aria-controls="p-midia" aria-selected="false" tabindex="-1">Fotos e vídeos <span class="count">{{ count($photos) + count($videos) }}</span></button>
                <button type="button" role="tab" id="tab-aval" aria-controls="p-aval" aria-selected="false" tabindex="-1">Avaliações <span class="count">{{ $listing->rating_count }}</span></button>
            </div>

            <section class="panel" role="tabpanel" id="p-sobre" aria-labelledby="tab-sobre">
                @if ($listing->description)
                    <div class="block">
                        <h2>Apresentação</h2>
                        <div class="prose">
                            @foreach (preg_split('/\n\s*\n/', trim($listing->description)) ?: [] as $paragraph)
                                <p>{!! nl2br(e($paragraph)) !!}</p>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if (! empty($listing->specs))
                    <div class="block">
                        <h2>Características</h2>
                        <dl class="specs">
                            @foreach ($listing->specs as $spec)
                                <div><dt>{{ $spec['label'] }}</dt><dd>{{ $spec['value'] }}</dd></div>
                            @endforeach
                        </dl>
                    </div>
                @endif

                @if (! empty($listing->service_locations) || $hours !== [])
                    <div class="block block--split">
                        @if (! empty($listing->service_locations))
                            <div>
                                <h2>Onde atende</h2>
                                <ul class="checks">
                                    @foreach (DirectoryListing::LOCATIONS as $key => $label)
                                        @php($ok = in_array($key, $listing->service_locations, true))
                                        <li class="{{ $ok ? 'yes' : 'no' }}">{{ $label }}<span class="sr">{{ $ok ? ': sim' : ': não' }}</span></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        @if ($hours !== [])
                            <div>
                                <h2>Horários</h2>
                                <dl class="hours">
                                    @foreach ($hours as $h)
                                        <div><dt>{{ $h['days'] }}</dt><dd>{{ $h['hours'] }}</dd></div>
                                    @endforeach
                                </dl>
                            </div>
                        @endif
                    </div>
                @endif
            </section>

            <section class="panel" role="tabpanel" id="p-midia" aria-labelledby="tab-midia" hidden>
                @if ($photos === [] && $videos === [])
                    <div class="empty"><p class="muted">Ainda sem fotos.</p></div>
                @else
                    <div class="media-grid">
                        @foreach ($photos as $i => $url)
                            <button type="button" class="ph" data-index="{{ $i + 1 }}" aria-label="Abrir foto {{ $i + 1 }}"><img src="{{ $url }}" alt="" loading="lazy"></button>
                        @endforeach
                        @foreach ($videos as $url)
                            <video src="{{ $url }}" controls preload="metadata" playsinline></video>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="panel" role="tabpanel" id="p-aval" aria-labelledby="tab-aval" hidden>
                <div class="score" id="avaliacoes">
                    @if ($listing->rating_count > 0)
                        <span class="score__num">{{ number_format($listing->rating(), 1, ',', '') }}</span>
                        <div>
                            {!! $stars($listing->rating()) !!}
                            <p class="muted">Média de {{ $listing->rating_count }} {{ $listing->rating_count === 1 ? 'avaliação' : 'avaliações' }}</p>
                        </div>
                    @else
                        <div><p><strong>Ainda sem avaliações.</strong></p></div>
                    @endif
                    <p class="muted" style="margin-left:auto;max-width:28ch;font-size:.88rem">Só avalia quem foi atendida: o link chega depois do atendimento concluído.</p>
                </div>
                @if ($reviews->isNotEmpty())
                    <ul class="reviews">
                        @foreach ($reviews as $r)
                            <li class="review">
                                <div class="review__top">
                                    <span class="avatar" aria-hidden="true">{{ mb_substr($r->author_name, 0, 1) }}</span>
                                    <div>
                                        <strong>{{ $r->author_name }}</strong>
                                        <span class="muted">{{ $r->created_at->format('d/m/Y') }}</span>
                                    </div>
                                    {!! $stars((float) $r->rating) !!}
                                </div>
                                @if ($r->comment)<p>{{ $r->comment }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="side" aria-label="Valores e contato">
            <div class="price-card">
                <h2>Valores</h2>
                @if ($prices !== [])
                    <table class="prices">
                        <tbody>
                        @foreach ($prices as $v)
                            <tr><th scope="row">{{ $v['label'] }}</th><td>{{ DirectoryListing::money((int) $v['cents']) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="muted" style="margin-bottom:1rem">Consulte os valores com a profissional.</p>
                @endif
                @if (! empty($listing->payment_methods))
                    <p class="pay"><span class="muted">Aceita</span> {{ collect($listing->payment_methods)->map(fn ($k) => DirectoryListing::PAYMENTS[$k] ?? null)->filter()->implode(', ') }}</p>
                @endif

                @if ($hasWhatsapp)
                    <a class="btn btn--wa" href="{{ route('directory.whatsapp', $listing->slug) }}" target="_blank" rel="noopener nofollow">
                        <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6a2.7 2.7 0 0 0 1.8-1.2 2.2 2.2 0 0 0 .1-1.3c0-.1-.2-.2-.4-.3z"/></svg>
                        Chamar no WhatsApp
                    </a>
                @endif
                <a class="btn btn--book" href="{{ route('directory.book', $listing->slug) }}" rel="nofollow">Agendar horário</a>
                <div class="side__actions">
                    <button type="button" class="btn btn--ghost" data-fav="{{ $listing->slug }}" data-fav-label aria-pressed="false">Salvar</button>
                    <button type="button" class="btn btn--ghost" data-share>Compartilhar</button>
                </div>
            </div>

            <p class="side__note">
                Anúncio nº {{ $listing->id }}
                @if (config('mail.from.address'))
                    · <a href="mailto:{{ config('mail.from.address') }}?subject={{ rawurlencode('Denúncia do anúncio nº '.$listing->id) }}">Denunciar</a>
                @endif
            </p>
        </aside>
    </div>
</main>

<div class="sticky-cta">
    <div>
        @if ($mainPrice !== null)
            <strong>{{ DirectoryListing::money((int) $mainPrice['cents']) }}</strong>
            <span class="muted">{{ $mainPrice['label'] }}</span>
        @else
            <strong>{{ $listing->title }}</strong>
        @endif
    </div>
    <a class="btn btn--wa" href="{{ $contactUrl }}" @if ($hasWhatsapp) target="_blank" rel="noopener nofollow" @else rel="nofollow" @endif>{{ $hasWhatsapp ? 'Chamar no WhatsApp' : 'Agendar horário' }}</a>
</div>

<div class="lightbox" role="dialog" aria-modal="true" aria-label="Foto ampliada" hidden>
    <button type="button" class="lightbox__close" aria-label="Fechar">×</button>
    <button type="button" class="lightbox__nav lightbox__prev" aria-label="Foto anterior">‹</button>
    <div class="lightbox__stage"><span class="ph__icon" aria-hidden="true"></span><span class="lightbox__count"></span></div>
    <button type="button" class="lightbox__nav lightbox__next" aria-label="Próxima foto">›</button>
</div>
@endsection

@push('after')
<script>window.DIR_FOTOS = @json($photos);</script>
@endpush
