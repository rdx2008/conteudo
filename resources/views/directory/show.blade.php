@extends('layouts.directory')

@php
    use App\Models\DirectoryListing;
    $photos = $listing->allPhotoUrls();
    $videos = $listing->videoUrls();
    $cityName = $listing->city?->name;
    $place = collect([$listing->neighborhood?->name, $listing->city !== null ? $listing->city->name.' – '.$listing->city->state : null])->filter()->implode(', ');
    $stars = function (float $nota): string {
        $cheias = (int) round($nota);
        $out = '<span class="stars" aria-label="'.e(__('Nota :nota de 5', ['nota' => number_format($nota, 1, ',', '')])).'">';
        for ($i = 1; $i <= 5; $i++) {
            $out .= '<span class="'.($i <= $cheias ? 'on' : 'off').'" aria-hidden="true">★</span>';
        }

        return $out.'</span>';
    };
    $mainPrice = $prices[0] ?? null;
    $en = app()->getLocale() === 'en';
    $dayNames = ['Seg' => 'Mon', 'Ter' => 'Tue', 'Qua' => 'Wed', 'Qui' => 'Thu', 'Sex' => 'Fri', 'Sáb' => 'Sat', 'Dom' => 'Sun', ' a ' => '–'];
    $tr = fn (string $s): string => $en ? strtr($s, [...$dayNames, ' às ' => ' – ', 'Fechado' => 'Closed']) : $s;
    $contactUrl = $hasWhatsapp ? route('directory.whatsapp', $listing->slug) : route('directory.book', $listing->slug);
@endphp

@section('title', $listing->title.($cityName ? ' · '.__('Massagista em :cidade', ['cidade' => $cityName]) : '').' · '.__('Anúncios'))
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

    <nav class="crumbs" aria-label="{{ __('Você está em') }}">
        <a href="{{ route('directory.home') }}">{{ __('Início') }}</a>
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
    <section class="gallery" aria-label="{{ __('Fotos') }}">
        @for ($i = 1; $i <= 5; $i++)
            @if (isset($photos[$i - 1]))
                <button type="button" class="ph ph--{{ $i === 1 ? 'main' : 'thumb' }}" data-index="{{ $i }}" aria-label="{{ __('Abrir foto :n', ['n' => $i]) }}">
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
                    @if ($listing->isBoosted())<span class="tag tag--boost">✦ {{ __('Destaque') }}</span>@endif
                    @if ($listing->isAvailableNow())<span class="dot">{{ __('Disponível agora') }}</span>@endif
                    <span class="muted">{{ __('Atualizado :quando', ['quando' => $listing->updated_at?->diffForHumans()]) }}</span>
                </div>
                <h1 class="name">
                    {{ $listing->title }}
                    @if ($listing->isVerified())
                        <span class="verified" title="{{ __('Perfil conferido pela nossa equipe') }}">
                            <svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true"><path d="M10 1l2.4 1.8 3-.2.9 2.9 2.4 1.8-1 2.8 1 2.8-2.4 1.8-.9 2.9-3-.2L10 19l-2.4-1.8-3 .2-.9-2.9L1.3 12.7l1-2.8-1-2.8 2.4-1.8.9-2.9 3 .2z" fill="currentColor"/><path d="M6.5 10.2l2.3 2.3 4.7-4.7" stroke="#fff" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            <span class="sr">{{ __('Verificada') }}</span>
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
                        <span class="muted">({{ $listing->rating_count }} {{ $listing->rating_count === 1 ? __('avaliação') : __('avaliações') }})</span>
                    </a>
                @endif
            </header>

            <div class="tabs" role="tablist" aria-label="{{ __('Seções do perfil') }}">
                <button type="button" role="tab" id="tab-sobre" aria-controls="p-sobre" aria-selected="true">{{ __('Sobre') }}</button>
                <button type="button" role="tab" id="tab-midia" aria-controls="p-midia" aria-selected="false" tabindex="-1">{{ __('Fotos e vídeos') }} <span class="count">{{ count($photos) + count($videos) }}</span></button>
                <button type="button" role="tab" id="tab-aval" aria-controls="p-aval" aria-selected="false" tabindex="-1">{{ __('Avaliações') }} <span class="count">{{ $listing->rating_count }}</span></button>
            </div>

            <section class="panel" role="tabpanel" id="p-sobre" aria-labelledby="tab-sobre">
                @if ($listing->description)
                    <div class="block">
                        <h2>{{ __('Apresentação') }}</h2>
                        <div class="prose">
                            @foreach (preg_split('/\n\s*\n/', trim($listing->description)) ?: [] as $paragraph)
                                <p>{!! nl2br(e($paragraph)) !!}</p>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if (! empty($listing->specs))
                    <div class="block">
                        <h2>{{ __('Características') }}</h2>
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
                                <h2>{{ __('Onde atende') }}</h2>
                                <ul class="checks">
                                    @foreach (DirectoryListing::LOCATIONS as $key => $label)
                                        @php($ok = in_array($key, $listing->service_locations, true))
                                        <li class="{{ $ok ? 'yes' : 'no' }}">{{ __($label) }}<span class="sr">{{ $ok ? ': '.__('sim') : ': '.__('não') }}</span></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        @if ($hours !== [])
                            <div>
                                <h2>{{ __('Horários') }}</h2>
                                <dl class="hours">
                                    @foreach ($hours as $h)
                                        <div><dt>{{ $tr($h['days']) }}</dt><dd>{{ $tr($h['hours']) }}</dd></div>
                                    @endforeach
                                </dl>
                            </div>
                        @endif
                    </div>
                @endif
            </section>

            <section class="panel" role="tabpanel" id="p-midia" aria-labelledby="tab-midia" hidden>
                @if ($photos === [] && $videos === [])
                    <div class="empty"><p class="muted">{{ __('Ainda sem fotos.') }}</p></div>
                @else
                    <div class="media-grid">
                        @foreach ($photos as $i => $url)
                            <button type="button" class="ph" data-index="{{ $i + 1 }}" aria-label="{{ __('Abrir foto :n', ['n' => $i + 1]) }}"><img src="{{ $url }}" alt="" loading="lazy"></button>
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
                            <p class="muted">{{ __('Média de') }} {{ $listing->rating_count }} {{ $listing->rating_count === 1 ? __('avaliação') : __('avaliações') }}</p>
                        </div>
                    @else
                        <div><p><strong>{{ __('Ainda sem avaliações.') }}</strong></p></div>
                    @endif
                    <p class="muted" style="margin-left:auto;max-width:28ch;font-size:.88rem">{{ __('Só avalia quem foi atendido: o link chega depois do atendimento concluído.') }}</p>
                </div>
                @if ($reviews->isNotEmpty())
                    <ul class="reviews">
                        @foreach ($reviews as $r)
                            <li class="review">
                                <div class="review__top">
                                    <span class="avatar" aria-hidden="true">{{ mb_substr($r->author_name, 0, 1) }}</span>
                                    <div>
                                        <strong>{{ $r->author_name }}</strong>
                                        <span class="muted">{{ $r->created_at->format(app()->getLocale() === 'en' ? 'm/d/Y' : 'd/m/Y') }}</span>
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

        <aside class="side" aria-label="{{ __('Valores e contato') }}">
            <div class="price-card">
                <h2>{{ __('Valores') }}</h2>
                @if ($prices !== [])
                    <table class="prices">
                        <tbody>
                        @foreach ($prices as $v)
                            <tr><th scope="row">{{ $v['label'] }}</th><td>{{ DirectoryListing::money((int) $v['cents']) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="muted" style="margin-bottom:1rem">{{ __('Consulte os valores com a profissional.') }}</p>
                @endif
                @if (! empty($listing->payment_methods))
                    <p class="pay"><span class="muted">{{ __('Aceita') }}</span> {{ collect($listing->payment_methods)->map(fn ($k) => isset(DirectoryListing::PAYMENTS[$k]) ? __(DirectoryListing::PAYMENTS[$k]) : null)->filter()->implode(', ') }}</p>
                @endif

                @if ($hasWhatsapp)
                    <a class="btn btn--wa" href="{{ route('directory.whatsapp', $listing->slug) }}" target="_blank" rel="noopener nofollow">
                        <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6a2.7 2.7 0 0 0 1.8-1.2 2.2 2.2 0 0 0 .1-1.3c0-.1-.2-.2-.4-.3z"/></svg>
                        {{ __('Chamar no WhatsApp') }}
                    </a>
                @endif
                <a class="btn btn--book" href="{{ route('directory.book', $listing->slug) }}" rel="nofollow">{{ __('Agendar horário') }}</a>
                <div class="side__actions">
                    <button type="button" class="btn btn--ghost" data-fav="{{ $listing->slug }}" data-fav-label aria-pressed="false">{{ __('Salvar') }}</button>
                    <button type="button" class="btn btn--ghost" data-share>{{ __('Compartilhar') }}</button>
                </div>

                {{-- "Me avise": o número só vale depois de confirmado no próprio WhatsApp. --}}
                @php($alertStatus = session('alert_status'))
                <details class="notify" @if ($alertStatus || $errors->alert->any()) open @endif>
                    <summary>
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
                        {{ __('Me avise quando estiver disponível') }}
                    </summary>
                    @if ($alertStatus === 'sent')
                        <p class="notify__ok" role="status">{{ __('Enviamos uma mensagem no seu WhatsApp. Toque no link dela para confirmar o aviso.') }}</p>
                    @elseif ($alertStatus === 'already')
                        <p class="notify__ok" role="status">{{ __('Este número já recebe o aviso deste anúncio.') }}</p>
                    @elseif ($alertStatus === 'limit')
                        <p class="field-error" role="alert">{{ __('Este número já acompanha muitos anúncios. Pare algum aviso antes de criar outro.') }}</p>
                    @else
                        <form method="POST" action="{{ route('directory.alerts.store', $listing->slug) }}" class="notify__form">
                            @csrf
                            <label for="notify-phone" class="sr">{{ __('Seu WhatsApp') }}</label>
                            <input id="notify-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" placeholder="{{ __('Seu WhatsApp com DDD') }}" value="{{ old('phone') }}" required>
                            <button type="submit" class="btn btn--ghost">{{ __('Avisar') }}</button>
                        </form>
                        @error('phone', 'alert')<p class="field-error">{{ $message }}</p>@enderror
                        <p class="notify__note">{{ __('Só para este aviso, no máximo um a cada :h h. A profissional não vê o seu número. Dá para parar a qualquer momento.', ['h' => \App\Domains\Directory\AvailabilityAlerts::COOLDOWN_HOURS]) }}</p>
                    @endif
                </details>
            </div>

            <p class="side__note">
                {{ __('Anúncio nº :n', ['n' => $listing->id]) }}
                @if (config('mail.from.address'))
                    · <a href="mailto:{{ config('mail.from.address') }}?subject={{ rawurlencode(__('Denúncia do anúncio nº :n', ['n' => $listing->id])) }}">{{ __('Denunciar') }}</a>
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
    <a class="btn btn--wa" href="{{ $contactUrl }}" @if ($hasWhatsapp) target="_blank" rel="noopener nofollow" @else rel="nofollow" @endif>{{ $hasWhatsapp ? __('Chamar no WhatsApp') : __('Agendar horário') }}</a>
</div>

<div class="lightbox" role="dialog" aria-modal="true" aria-label="{{ __('Foto ampliada') }}" hidden>
    <button type="button" class="lightbox__close" aria-label="{{ __('Fechar') }}">×</button>
    <button type="button" class="lightbox__nav lightbox__prev" aria-label="{{ __('Foto anterior') }}">‹</button>
    <div class="lightbox__stage"><span class="ph__icon" aria-hidden="true"></span><span class="lightbox__count"></span></div>
    <button type="button" class="lightbox__nav lightbox__next" aria-label="{{ __('Próxima foto') }}">›</button>
</div>
@endsection

@push('after')
<script>window.DIR_FOTOS = @json($photos);</script>
@endpush
