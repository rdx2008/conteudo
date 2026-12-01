@extends('layouts.directory')

@php
    use App\Models\DirectoryListing;
    $place = $city !== null ? $city->name : 'todas as cidades';
    $baseRoute = $city !== null ? route('directory.city', $city->slug) : route('directory.home');
    $keep = fn (array $merge = [], array $drop = []) => $baseRoute.'?'.http_build_query(array_filter(
        array_merge(\Illuminate\Support\Arr::except(request()->query(), array_merge(['page'], $drop)), $merge),
        fn ($v) => $v !== null && $v !== '' && $v !== [],
    ));
@endphp

@section('title', $city !== null ? 'Massagistas em '.$city->name.' – '.$city->state.' · Diretório' : 'Diretório de massagistas · '.config('app.name'))
@section('description', $city !== null
    ? 'Profissionais de massagem em '.$city->name.' – '.$city->state.': fotos, valores, horários e avaliações. Agende direto com a profissional.'
    : 'Encontre profissionais de massagem perto de você: fotos, valores, horários e avaliações.')
@section('canonical', $baseRoute)
@if ($filters['bairro'] !== '' || $filters['tipo'] !== '' || $activeFilters > 0 || request('page'))
    @section('robots', 'noindex,follow')
@endif

@section('content')
<main id="conteudo" class="wrap">

    <nav class="crumbs" aria-label="Você está em">
        <a href="{{ route('directory.home') }}">Início</a>
        @if ($city !== null)
            <span aria-hidden="true">/</span>
            <span>{{ $city->state }}</span>
            <span aria-hidden="true">/</span>
            <span aria-current="page">{{ $city->name }}</span>
        @endif
    </nav>

    @if (session('search_miss'))
        <p class="notice">Não encontramos anúncios em “{{ session('search_miss') }}”. Veja as cidades com profissionais abaixo.</p>
    @endif

    <header class="list-head">
        <div>
            <h1 class="list-title">{{ $city !== null ? 'Massagistas em '.$city->name : 'Massagistas' }}</h1>
            <p class="muted">{{ $listings->total() }} {{ $listings->total() === 1 ? 'perfil ativo' : 'perfis ativos' }} · {{ $place }}</p>
        </div>
        <button class="btn btn--ghost filter-open" type="button" aria-controls="filtros" aria-expanded="false">
            <svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path d="M3 5h14M6 10h8M8.5 15h3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
            Filtros @if ($activeFilters > 0)<span class="count">{{ $activeFilters }}</span>@endif
        </button>
    </header>

    @if ($neighborhoods->isNotEmpty())
        <nav class="chips" aria-label="Filtrar por bairro">
            <a class="chip" href="{{ $keep([], ['bairro']) }}" @if ($filters['bairro'] === '') aria-current="true" @endif>Todos</a>
            @foreach ($neighborhoods as $n)
                <a class="chip" href="{{ $keep(['bairro' => $n->slug]) }}" @if ($filters['bairro'] === $n->slug) aria-current="true" @endif>{{ $n->name }}</a>
            @endforeach
        </nav>
    @elseif ($city === null && $otherCities->isNotEmpty())
        <nav class="chips" aria-label="Cidades">
            @foreach ($otherCities as $c)
                <a class="chip" href="{{ route('directory.city', $c->slug) }}">{{ $c->label() }}</a>
            @endforeach
        </nav>
    @endif

    <div class="list-layout">

        <form class="filters" id="filtros" method="GET" action="{{ $baseRoute }}" aria-label="Filtros">
            <div class="filters__top">
                <h2>Filtros</h2>
                <button class="filters__close" type="button" aria-label="Fechar filtros">×</button>
            </div>

            @if ($filters['bairro'] !== '')<input type="hidden" name="bairro" value="{{ $filters['bairro'] }}">@endif
            <input type="hidden" name="ordem" value="{{ $filters['ordem'] === 'relevancia' ? '' : $filters['ordem'] }}">

            <fieldset class="fgroup">
                <legend>Mostrar</legend>
                <label class="switch"><input type="checkbox" name="verificadas" value="1" @checked($filters['verificadas'])> <span>Só verificadas</span></label>
                <label class="switch"><input type="checkbox" name="disponivel" value="1" @checked($filters['disponivel'])> <span>Disponível agora</span></label>
                <label class="switch"><input type="checkbox" name="video" value="1" @checked($filters['video'])> <span>Com vídeo</span></label>
            </fieldset>

            @if ($types->isNotEmpty())
                <fieldset class="fgroup">
                    <legend><label for="f-tipo">Tipo de massagem</label></legend>
                    <select id="f-tipo" name="tipo">
                        <option value="">Todos os tipos</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->slug }}" @selected($filters['tipo'] === $type->slug)>{{ $type->name }}</option>
                        @endforeach
                    </select>
                </fieldset>
            @endif

            <fieldset class="fgroup">
                <legend>Atendimento</legend>
                @foreach (DirectoryListing::LOCATIONS as $key => $label)
                    <label class="check"><input type="checkbox" name="local[]" value="{{ $key }}" @checked(in_array($key, $filters['local'], true))> <span>{{ $label }}</span></label>
                @endforeach
            </fieldset>

            <fieldset class="fgroup">
                <legend>Valor a partir de</legend>
                <label class="check"><input type="radio" name="valor" value="" @checked($filters['valor'] === '')> <span>Qualquer valor</span></label>
                @foreach (DirectoryListing::PRICE_RANGES as $key => [$label])
                    <label class="check"><input type="radio" name="valor" value="{{ $key }}" @checked($filters['valor'] === $key)> <span>{{ $label }}</span></label>
                @endforeach
            </fieldset>

            <fieldset class="fgroup">
                <legend>Pagamento</legend>
                @foreach (DirectoryListing::PAYMENTS as $key => $label)
                    <label class="check"><input type="checkbox" name="pagamento[]" value="{{ $key }}" @checked(in_array($key, $filters['pagamento'], true))> <span>{{ $label }}</span></label>
                @endforeach
            </fieldset>

            @if ($activeFilters > 0)
                <p class="filters__actions--desk"><a class="filters__clear" href="{{ $keep([], ['verificadas', 'disponivel', 'video', 'tipo', 'local', 'pagamento', 'valor']) }}">Limpar filtros</a></p>
            @endif
            <noscript><button class="btn btn--solid" type="submit">Aplicar</button></noscript>

            <div class="filters__actions">
                <a class="btn btn--ghost" href="{{ $keep([], ['verificadas', 'disponivel', 'video', 'tipo', 'local', 'pagamento', 'valor']) }}">Limpar</a>
                <button class="btn btn--solid" type="submit">Ver resultados</button>
            </div>
        </form>

        <section class="results" aria-label="Resultados">
            <div class="results__bar">
                <p class="muted">
                    @if ($listings->total() > 0)
                        Mostrando {{ $listings->firstItem() }}–{{ $listings->lastItem() }} de {{ $listings->total() }}
                    @else
                        Nenhum perfil
                    @endif
                </p>
                <label class="sort">
                    <span class="muted">Ordenar por</span>
                    <select data-sort aria-label="Ordenar por">
                        @foreach (['relevancia' => 'Relevância', 'avaliadas' => 'Mais bem avaliadas', 'recentes' => 'Mais recentes', 'menor' => 'Menor valor', 'maior' => 'Maior valor'] as $key => $label)
                            <option value="{{ $key === 'relevancia' ? '' : $key }}" @selected($filters['ordem'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            @if ($listings->isEmpty())
                <div class="empty">
                    <p><strong>Nenhuma profissional encontrada com esses filtros.</strong></p>
                    <p class="muted">Tente tirar algum filtro ou ver outra cidade.</p>
                </div>
            @else
                <ul class="cards">
                    @foreach ($listings as $a)
                        @php($photos = 1 + count($a->photos ?? []))
                        <li class="card">
                            <a class="card__link" href="{{ route('directory.show', $a->slug) }}">
                                <div class="card__media ph">
                                    @if ($a->coverUrl())
                                        <img src="{{ $a->coverUrl() }}" alt="" loading="lazy">
                                    @else
                                        <span class="ph__icon" aria-hidden="true"></span>
                                    @endif
                                    <div class="card__tags">
                                        @if ($a->isAvailableNow())<span class="tag tag--live">Disponível</span>@endif
                                        @if (! empty($a->videos))<span class="tag">Vídeo</span>@endif
                                    </div>
                                    @if ($a->coverUrl())
                                        <span class="card__count" aria-label="{{ $photos }} fotos">{{ $photos }}</span>
                                    @endif
                                </div>
                                <div class="card__body">
                                    <h2 class="card__name">
                                        {{ $a->title }}
                                        @if ($a->isVerified())
                                            <svg class="card__ok" viewBox="0 0 20 20" width="16" height="16" role="img" aria-label="Verificada"><path d="M10 1l2.4 1.8 3-.2.9 2.9 2.4 1.8-1 2.8 1 2.8-2.4 1.8-.9 2.9-3-.2L10 19l-2.4-1.8-3 .2-.9-2.9L1.3 12.7l1-2.8-1-2.8 2.4-1.8.9-2.9 3 .2z" fill="currentColor"/><path d="M6.5 10.2l2.3 2.3 4.7-4.7" stroke="#fff" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        @endif
                                    </h2>
                                    <p class="card__place">
                                        @if ($a->isAvailableNow())<span class="dot dot--sm"><span class="sr">Disponível agora</span></span>@endif
                                        {{ $a->neighborhood?->name ?? $a->city?->name }}@if ($city === null && $a->neighborhood !== null && $a->city !== null), {{ $a->city->name }}@endif
                                    </p>
                                    @if ($a->types->isNotEmpty())
                                        <p class="card__types">{{ $a->types->pluck('name')->implode(' · ') }}</p>
                                    @endif
                                    <div class="card__foot">
                                        @if ($a->rating_count > 0)
                                            <span class="card__rate"><span class="star" aria-hidden="true">★</span> {{ number_format($a->rating(), 1, ',', '') }} <span class="muted">({{ $a->rating_count }})</span></span>
                                        @else
                                            <span class="muted">Novo</span>
                                        @endif
                                        @if ($a->price_from_cents)
                                            <span class="card__price"><small>a partir de</small>{{ DirectoryListing::money($a->price_from_cents) }}</span>
                                        @endif
                                    </div>
                                </div>
                            </a>
                            <button class="card__fav" type="button" data-fav="{{ $a->slug }}" aria-pressed="false" aria-label="Salvar {{ $a->title }}">
                                <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 20.5s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7.6a4.3 4.3 0 0 1 7.5 2.7c0 5.6-7.5 10.2-7.5 10.2z" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linejoin="round"/></svg>
                            </button>
                        </li>
                    @endforeach
                </ul>

                @if ($listings->hasPages())
                    @php($current = $listings->currentPage())
                    @php($last = $listings->lastPage())
                    <nav class="pager" aria-label="Paginação">
                        <a href="{{ $listings->previousPageUrl() ?? '#' }}" class="pager__step" @if ($listings->onFirstPage()) aria-disabled="true" @endif>Anterior</a>
                        @foreach (range(1, $last) as $p)
                            @if ($p === 1 || $p === $last || abs($p - $current) <= 1)
                                <a href="{{ $listings->url($p) }}" @if ($p === $current) aria-current="page" @endif>{{ $p }}</a>
                            @elseif (abs($p - $current) === 2)
                                <span aria-hidden="true">…</span>
                            @endif
                        @endforeach
                        <a href="{{ $listings->nextPageUrl() ?? '#' }}" class="pager__step" @if (! $listings->hasMorePages()) aria-disabled="true" @endif>Próxima</a>
                    </nav>
                @endif
            @endif

            @if ($otherCities->isNotEmpty())
                <section class="nearby" aria-labelledby="perto" style="margin-top:2rem">
                    <h2 id="perto">{{ $city !== null ? 'Outras cidades' : 'Cidades com profissionais' }}</h2>
                    <ul>
                        @foreach ($otherCities as $c)
                            <li><a href="{{ route('directory.city', $c->slug) }}">{{ $c->label() }}</a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </section>
    </div>
</main>

<div class="filters-backdrop" hidden></div>
@endsection
