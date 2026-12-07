@extends('layouts.directory')

@php
    use App\Models\DirectoryListing;
    use App\Support\Phone;
    $platformUrl = (app()->isProduction() ? 'https' : request()->getScheme()).'://'.config('platform.hosts.platform').(request()->getPort() && ! in_array(request()->getPort(), [80, 443], true) ? ':'.request()->getPort() : '');
    $baseRoute = match (true) {
        $city !== null && $hood !== null => route('directory.city.neighborhood', [$city->slug, $hood->slug]),
        $city !== null && $kind !== null => route('directory.city.type', [$city->slug, $kind->slug]),
        $city !== null => route('directory.city', $city->slug),
        default => route('directory.home'),
    };
    $cityUrl = $city !== null ? route('directory.city', $city->slug) : route('directory.home');
    $current = array_filter(request()->query(), fn ($v) => $v !== null && $v !== '' && $v !== []);
    $withoutPath = fn (array $drop = []) => http_build_query(array_filter(\Illuminate\Support\Arr::except($current, array_merge(['page'], $drop)), fn ($v) => $v !== null && $v !== '' && $v !== []));
    $keep = fn (array $merge = [], array $drop = []) => $baseRoute.'?'.http_build_query(array_filter(
        array_merge(\Illuminate\Support\Arr::except($current, array_merge(['page'], $drop)), $merge),
        fn ($v) => $v !== null && $v !== '' && $v !== [],
    ));
    $clearAll = $keep([], ['verificadas', 'disponivel', 'video', 'avaliacoes', 'tipo', 'local', 'pagamento', 'valor']);
    // Filtros rápidos: clicar liga, clicar de novo desliga.
    $quick = [
        [__('Disponível agora'), 'disponivel', $filters['disponivel'], ['disponivel' => 1], true],
        [__('Verificadas'), 'verificadas', $filters['verificadas'], ['verificadas' => 1], false],
        [__('Com vídeo'), 'video', $filters['video'], ['video' => 1], false],
        [__('Com avaliações'), 'avaliacoes', $filters['avaliacoes'], ['avaliacoes' => 1], false],
        [__('Atende em hotel'), 'local', in_array('hotel', $filters['local'], true), ['local' => ['hotel']], false],
        [__('Atende em domicílio'), 'local', in_array('domicilio', $filters['local'], true), ['local' => ['domicilio']], false],
        [__('Até R$ 150'), 'valor', $filters['valor'] === 'ate-150', ['valor' => 'ate-150'], false],
    ];
@endphp

@section('title', $seo['title'])
@section('description', $seo['description'])
@section('canonical', $seo['canonical'])
@if (! $seo['indexable'])
    @section('robots', 'noindex,follow')
@endif

@push('head')
@foreach ($seo['schemas'] as $schema)
<script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endforeach
@endpush

@section('content')
<main id="conteudo" class="wrap">

    {{-- Trilha só nas subpáginas: na home ela seria só "Início". --}}
    @if ($city !== null)
    <nav class="crumbs" aria-label="{{ __('Você está em') }}">
        <a href="{{ route('directory.home') }}">{{ __('Início') }}</a>
        @if ($city !== null)
            <span aria-hidden="true">/</span>
            <span>{{ $city->state }}</span>
            <span aria-hidden="true">/</span>
            @if ($hood !== null || $kind !== null)
                <a href="{{ $cityUrl }}">{{ $city->name }}</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page">{{ $hood?->name ?? $kind?->name }}</span>
            @else
                <span aria-current="page">{{ $city->name }}</span>
            @endif
        @endif
    </nav>
    @endif

    @if (session('search_miss'))
        <p class="notice">{{ __('Não encontramos anúncios em “:busca”. Veja as cidades com profissionais abaixo.', ['busca' => session('search_miss')]) }}</p>
    @endif

    <header class="hero hero--photo">
        <span class="kicker">{{ __('Anúncios') }}</span>
        <h1 class="list-title">{{ $seo['heading']['pre'] }}<em>{{ $seo['heading']['em'] }}</em>{{ $seo['heading']['post'] }}</h1>
        <p class="muted">{{ $listings->total() }} {{ $listings->total() === 1 ? __('perfil ativo') : __('perfis ativos') }}{{ $city !== null ? '' : ' '.__('em todas as cidades') }} · {{ __('atendimento com hora marcada') }}</p>
        @if ($city === null)
            <form class="hero-search city-suggest" action="{{ route('directory.search') }}" method="GET" role="search">
                <label class="sr" for="busca-hero">{{ __('Buscar por cidade') }}</label>
                <input id="busca-hero" name="q" type="search" placeholder="{{ __('Em qual cidade você está?') }}" autocomplete="off" data-city-suggest>
                <button type="submit">{{ __('Buscar') }}</button>
            </form>
        @endif
    </header>

    @if ($stories->isNotEmpty())
        <nav class="stories" aria-label="{{ __('Destaques') }}">
            @foreach ($stories as $s)
                <a class="story @if ($s->isBoosted()) story--boost @endif @if ($s->isAvailableNow()) story--live @endif" href="{{ route('directory.show', $s->slug) }}">
                    <span class="story__ring"><img class="story__img" src="{{ $s->coverUrl() }}" alt="" loading="lazy"></span>
                    <span class="story__name">{{ \Illuminate\Support\Str::before($s->title, ' ') }}</span>
                </a>
            @endforeach
        </nav>
    @endif

    @if ($neighborhoods->isNotEmpty())
        <details class="bairros" @if ($filters['bairro'] !== '') open @endif>
            <summary>{{ __('Busque por bairros') }}</summary>
            <nav class="chips" aria-label="{{ __('Filtrar por bairro') }}">
                <a class="chip" href="{{ $cityUrl }}{{ $withoutPath(['bairro']) !== '' ? '?'.$withoutPath(['bairro']) : '' }}" @if ($filters['bairro'] === '') aria-current="true" @endif>{{ __('Todos') }}</a>
                @foreach ($neighborhoods as $n)
                    <a class="chip" href="{{ route('directory.city.neighborhood', [$city->slug, $n->slug]) }}{{ $withoutPath(['bairro']) !== '' ? '?'.$withoutPath(['bairro']) : '' }}" @if ($filters['bairro'] === $n->slug) aria-current="true" @endif>{{ $n->name }}</a>
                @endforeach
            </nav>
        </details>
    @elseif ($city === null && $otherCities->isNotEmpty())
        <details class="bairros" open>
            <summary>{{ __('Escolha a cidade') }}</summary>
            <nav class="chips" aria-label="{{ __('Cidades') }}">
                @foreach ($otherCities as $c)
                    <a class="chip" href="{{ route('directory.city', $c->slug) }}">{{ $c->label() }}</a>
                @endforeach
            </nav>
        </details>
    @endif

    <nav class="quick" aria-label="{{ __('Filtros rápidos') }}">
        @foreach ($quick as [$label, $key, $on, $merge, $live])
            <a class="pill" href="{{ $on ? $keep([], [$key]) : $keep($merge) }}" aria-pressed="{{ $on ? 'true' : 'false' }}">
                @if ($live)<span class="dot-live" aria-hidden="true"></span>@endif{{ $label }}
            </a>
        @endforeach
    </nav>

    <div class="toolbar">
        <button class="btn btn--ghost filter-open" type="button" aria-controls="filtros" aria-expanded="false">
            <svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path d="M3 5h14M6 10h8M8.5 15h3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
            {{ __('Filtros') }} @if ($activeFilters > 0)<span class="count">{{ $activeFilters }}</span>@endif
        </button>
        @if ($activeFilters > 0)
            <a class="pill" href="{{ $clearAll }}">{{ __('Limpar filtros') }}</a>
        @endif
        <p class="toolbar__total">
            @if ($listings->total() > 0)
                {{ $listings->firstItem() }}–{{ $listings->lastItem() }} {{ __('de') }} {{ $listings->total() }}
            @else
                {{ __('Nenhum perfil') }}
            @endif
        </p>
        <label class="sort">
            <span class="muted">{{ __('Ordenar') }}</span>
            <select data-sort aria-label="{{ __('Ordenar por') }}">
                @foreach (['relevancia' => __('Relevância'), 'avaliadas' => __('Mais bem avaliadas'), 'recentes' => __('Mais recentes'), 'menor' => __('Menor valor'), 'maior' => __('Maior valor')] as $key => $label)
                    <option value="{{ $key === 'relevancia' ? '' : $key }}" @selected($filters['ordem'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </div>

    <form class="filters" id="filtros" method="GET" action="{{ $baseRoute }}" aria-label="{{ __('Filtros') }}" aria-hidden="true">
        <div class="filters__top">
            <h2>{{ __('Filtros') }}</h2>
            <button class="filters__close" type="button" aria-label="{{ __('Fechar filtros') }}">×</button>
        </div>

        @if ($filters['bairro'] !== '' && $hood === null)<input type="hidden" name="bairro" value="{{ $filters['bairro'] }}">@endif
        <input type="hidden" name="ordem" value="{{ $filters['ordem'] === 'relevancia' ? '' : $filters['ordem'] }}">

        <fieldset class="fgroup">
            <legend>{{ __('Mostrar') }}</legend>
            <label class="switch"><input type="checkbox" name="verificadas" value="1" @checked($filters['verificadas'])> <span>{{ __('Só verificadas') }}</span></label>
            <label class="switch"><input type="checkbox" name="disponivel" value="1" @checked($filters['disponivel'])> <span>{{ __('Disponível agora') }}</span></label>
            <label class="switch"><input type="checkbox" name="video" value="1" @checked($filters['video'])> <span>{{ __('Com vídeo') }}</span></label>
            <label class="switch"><input type="checkbox" name="avaliacoes" value="1" @checked($filters['avaliacoes'])> <span>{{ __('Com avaliações') }}</span></label>
        </fieldset>

        @if ($types->isNotEmpty())
            <fieldset class="fgroup">
                <legend><label for="f-tipo">{{ __('Tipo de massagem') }}</label></legend>
                <select id="f-tipo" name="tipo">
                    <option value="">{{ __('Todos os tipos') }}</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->slug }}" @selected($filters['tipo'] === $type->slug)>{{ $type->name }}</option>
                    @endforeach
                </select>
            </fieldset>
        @endif

        <fieldset class="fgroup">
            <legend>{{ __('Atendimento') }}</legend>
            @foreach (DirectoryListing::LOCATIONS as $key => $label)
                <label class="check"><input type="checkbox" name="local[]" value="{{ $key }}" @checked(in_array($key, $filters['local'], true))> <span>{{ __($label) }}</span></label>
            @endforeach
        </fieldset>

        <fieldset class="fgroup">
            <legend>{{ __('Valor a partir de') }}</legend>
            <label class="check"><input type="radio" name="valor" value="" @checked($filters['valor'] === '')> <span>{{ __('Qualquer valor') }}</span></label>
            @foreach (DirectoryListing::PRICE_RANGES as $key => [$label])
                <label class="check"><input type="radio" name="valor" value="{{ $key }}" @checked($filters['valor'] === $key)> <span>{{ __($label) }}</span></label>
            @endforeach
        </fieldset>

        <fieldset class="fgroup">
            <legend>{{ __('Pagamento') }}</legend>
            @foreach (DirectoryListing::PAYMENTS as $key => $label)
                <label class="check"><input type="checkbox" name="pagamento[]" value="{{ $key }}" @checked(in_array($key, $filters['pagamento'], true))> <span>{{ __($label) }}</span></label>
            @endforeach
        </fieldset>

        <div class="filters__actions">
            <a class="btn btn--ghost" href="{{ $clearAll }}">{{ __('Limpar') }}</a>
            <button class="btn btn--solid" type="submit">{{ __('Ver resultados') }}</button>
        </div>
    </form>

    <section class="results" aria-label="{{ __('Resultados') }}">
        @if ($listings->isEmpty())
            <div class="empty">
                <p><strong>{{ __('Nenhuma profissional encontrada com esses filtros.') }}</strong></p>
                <p class="muted">{{ __('Tente tirar algum filtro ou ver outra cidade.') }}</p>
            </div>
        @else
            <ul class="cards">
                @foreach ($listings as $a)
                    @php($photos = 1 + count($a->photos ?? []))
                    @php($wa = Phone::whatsapp($a->tenant->whatsapp) !== null)
                    <li class="card @if ($a->isBoosted()) card--boost @endif">
                        <a class="card__link" href="{{ route('directory.show', $a->slug) }}">
                            <div class="card__media">
                                @if ($a->coverUrl())
                                    <img src="{{ $a->coverUrl() }}" alt="{{ $a->title }}" loading="lazy">
                                @else
                                    <span class="ph__icon" aria-hidden="true"></span>
                                @endif
                                <div class="card__tags">
                                    @if ($a->isBoosted())<span class="tag tag--boost">✦ {{ __('Destaque') }}</span>@endif
                                    @if ($a->isAvailableNow())<span class="tag tag--live">{{ __('Disponível') }}</span>@endif
                                    @if (! empty($a->videos))<span class="tag">{{ __('Vídeo') }}</span>@endif
                                </div>
                                @if ($a->coverUrl() && $photos > 1)
                                    <span class="card__count" aria-label="{{ $photos }} {{ __('fotos') }}">{{ $photos }}</span>
                                @endif
                                <div class="card__body">
                                    <h2 class="card__name">
                                        {{ $a->title }}
                                        @if ($a->isVerified())
                                            <svg class="card__ok" viewBox="0 0 20 20" width="18" height="18" role="img" aria-label="{{ __('Verificada') }}"><path d="M10 1l2.4 1.8 3-.2.9 2.9 2.4 1.8-1 2.8 1 2.8-2.4 1.8-.9 2.9-3-.2L10 19l-2.4-1.8-3 .2-.9-2.9L1.3 12.7l1-2.8-1-2.8 2.4-1.8.9-2.9 3 .2z" fill="currentColor"/><path d="M6.5 10.2l2.3 2.3 4.7-4.7" stroke="#0a0a0a" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        @endif
                                    </h2>
                                    <p class="card__place">
                                        @if ($a->isAvailableNow())<span class="dot dot--sm"><span class="sr">{{ __('Disponível agora') }}</span></span>@endif
                                        {{ $a->neighborhood?->name ?? $a->city?->name }}@if ($city === null && $a->neighborhood !== null && $a->city !== null), {{ $a->city->name }}@endif
                                    </p>
                                    @if ($a->types->isNotEmpty())
                                        <p class="card__types">{{ $a->types->pluck('name')->implode(' · ') }}</p>
                                    @endif
                                    <div class="card__foot">
                                        @if ($a->rating_count > 0)
                                            <span class="card__rate"><span class="star" aria-hidden="true">★</span> {{ number_format($a->rating(), 1, ',', '') }} <span class="muted">({{ $a->rating_count }})</span></span>
                                        @else
                                            <span>{{ __('Anúncio novo') }}</span>
                                        @endif
                                        @if ($a->price_from_cents)
                                            <span class="card__price"><small>{{ __('a partir de') }}</small>{{ DirectoryListing::money($a->price_from_cents) }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </a>
                        <button class="card__fav" type="button" data-fav="{{ $a->slug }}" aria-pressed="false" aria-label="{{ __('Salvar') }} {{ $a->title }}">
                            <svg viewBox="0 0 24 24" width="19" height="19" aria-hidden="true"><path d="M12 20.5s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7.6a4.3 4.3 0 0 1 7.5 2.7c0 5.6-7.5 10.2-7.5 10.2z" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linejoin="round"/></svg>
                        </button>
                        <div class="card__actions @if (! $wa) card__actions--single @endif">
                            @if ($wa)
                                <a class="card__wa" href="{{ route('directory.whatsapp', $a->slug) }}" target="_blank" rel="noopener nofollow">
                                    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6a2.7 2.7 0 0 0 1.8-1.2 2.2 2.2 0 0 0 .1-1.3c0-.1-.2-.2-.4-.3z"/></svg>
                                    {{ __('Contato') }}
                                </a>
                            @endif
                            <a class="card__more" href="{{ route('directory.show', $a->slug) }}">{{ __('Ver perfil') }}</a>
                        </div>
                    </li>

                    @if ($loop->iteration === 6 && ! $loop->last)
                        <li class="cards__banner">
                            <h2>{!! __('Anuncie o seu <em>perfil</em>') !!}</h2>
                            <p>{{ __('Apareça para quem procura massagem na sua cidade e receba o contato direto no WhatsApp.') }}</p>
                            <a class="btn btn--solid" href="{{ $platformUrl }}/seja-profissional">{{ __('Quero anunciar') }}</a>
                        </li>
                    @endif
                @endforeach
            </ul>

            @if ($listings->hasPages())
                @php($currentPage = $listings->currentPage())
                @php($last = $listings->lastPage())
                <nav class="pager" aria-label="{{ __('Paginação') }}">
                    <a href="{{ $listings->previousPageUrl() ?? '#' }}" class="pager__step" @if ($listings->onFirstPage()) aria-disabled="true" @endif>{{ __('Anterior') }}</a>
                    @foreach (range(1, $last) as $p)
                        @if ($p === 1 || $p === $last || abs($p - $currentPage) <= 1)
                            <a href="{{ $listings->url($p) }}" @if ($p === $currentPage) aria-current="page" @endif>{{ $p }}</a>
                        @elseif (abs($p - $currentPage) === 2)
                            <span aria-hidden="true">…</span>
                        @endif
                    @endforeach
                    <a href="{{ $listings->nextPageUrl() ?? '#' }}" class="pager__step" @if (! $listings->hasMorePages()) aria-disabled="true" @endif>{{ __('Próxima') }}</a>
                </nav>
            @endif
        @endif

        @if ($seo['about']['count'] > 0 && $seo['indexable'] && app()->getLocale() !== 'en')
            <section class="seo" aria-labelledby="sobre">
                <h2 id="sobre">Massagistas {{ $seo['about']['place'] }}</h2>
                @foreach ($seo['about']['paragraphs'] as $paragraph)
                    <p>{{ $paragraph }}</p>
                @endforeach
                <div class="faq">
                    @foreach ($seo['about']['faq'] as $item)
                        <details>
                            <summary>{{ $item['q'] }}</summary>
                            <p>{{ $item['a'] }}</p>
                        </details>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($otherCities->isNotEmpty())
            <section class="nearby" aria-labelledby="perto">
                <h2 id="perto">{{ $city !== null ? __('Outras cidades') : __('Cidades com profissionais') }}</h2>
                <ul>
                    @foreach ($otherCities as $c)
                        <li><a href="{{ route('directory.city', $c->slug) }}">{{ $c->label() }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </section>
</main>

<div class="filters-backdrop" hidden></div>
@endsection
