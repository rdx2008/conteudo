@extends('layouts.directory')

@section('title', 'Perto de mim · Anúncios')
@section('description', 'Veja no mapa as profissionais de massagem perto de você. Mostramos só o bairro de cada uma.')
@section('canonical', route('directory.map'))

@push('head')
    <link rel="stylesheet" href="{{ asset('diretorio/leaflet/leaflet.css') }}">
    <link rel="stylesheet" href="{{ asset('diretorio/mapa.css') }}?v={{ filemtime(public_path('diretorio/mapa.css')) }}">
@endpush

@section('content')
<main id="conteudo" class="mp">
    <section class="mp-top wrap">
        <div>
            <p class="mp-kicker">Perto de mim</p>
            <h1 class="mp-title">Quem atende <em>perto de você</em></h1>
            <p class="mp-safe">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/></svg>
                Mostramos só o bairro de cada profissional. Não salvamos a sua localização.
            </p>
        </div>
        <button type="button" class="mp-locate" data-locate>
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="3.5"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="8"/></svg>
            Usar minha localização
        </button>
    </section>

    @if ($places !== [])
        {{-- Filtros: tudo no navegador, sem recarregar a página. --}}
        <form class="mp-filters wrap" data-filters role="search" aria-label="Filtrar profissionais" onsubmit="return false">
            <div class="mp-f-row">
                <label class="mp-search">
                    <span class="sr">Buscar por nome ou bairro</span>
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <input type="search" name="q" placeholder="Nome ou bairro" autocomplete="off">
                </label>
                <button type="button" class="mp-more" data-more aria-expanded="false" aria-controls="mp-f-panel">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
                    Filtros <span class="mp-badge" data-badge hidden></span>
                </button>
                <label class="mp-sort"><span class="sr">Ordenar</span>
                    <select name="sort">
                        <option value="relevance">Destaques primeiro</option>
                        <option value="distance">Mais perto</option>
                        <option value="price">Menor preço</option>
                        <option value="rating">Melhor avaliadas</option>
                    </select>
                </label>
            </div>
            <div class="mp-chips" role="group" aria-label="Filtros rápidos">
                <label class="mp-chip"><input type="checkbox" name="now"> Disponível agora</label>
                <label class="mp-chip"><input type="checkbox" name="verified"> Verificadas</label>
                <label class="mp-chip"><input type="checkbox" name="rated"> Nota 4,5 ou mais</label>
                <label class="mp-chip"><input type="checkbox" name="area" checked> Só o que aparece no mapa</label>
            </div>
            <div class="mp-panel" id="mp-f-panel" data-panel hidden>
                <label>Tipo de massagem
                    <select name="type"><option value="">Todos</option>
                        @foreach ($types as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach
                    </select>
                </label>
                <label>Valor
                    <select name="price"><option value="">Qualquer valor</option>
                        @foreach ($priceRanges as $key => [$label, $min, $max])<option value="{{ $min }}-{{ $max ?? '' }}">{{ $label }}</option>@endforeach
                    </select>
                </label>
                <label>Onde atende
                    <select name="where"><option value="">Qualquer lugar</option>
                        @foreach ($locations as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                </label>
                <label>Distância
                    <select name="radius" data-radius><option value="">Qualquer distância</option>
                        <option value="2">Até 2 km</option><option value="5">Até 5 km</option><option value="10">Até 10 km</option><option value="25">Até 25 km</option>
                    </select>
                </label>
                <button type="button" class="mp-clear" data-clear>Limpar filtros</button>
            </div>
        </form>
    @endif

    <p class="mp-msg wrap" data-msg role="status" aria-live="polite" hidden></p>

    @if ($places === [])
        <section class="mp-empty wrap">
            <h2>Nenhuma profissional no mapa ainda</h2>
            <p>Veja <a href="{{ route('directory.home') }}">todos os anúncios por cidade</a>.</p>
        </section>
    @else
        <section class="mp-grid wrap">
            <div class="mp-map" data-map aria-label="Mapa com os bairros onde há profissionais" role="region"></div>
            <div class="mp-side">
                <p class="mp-count" data-count aria-live="polite"></p>
                <ul class="mp-list" data-list></ul>
                <button type="button" class="mp-showmore" data-showmore hidden>Mostrar mais</button>
            </div>
        </section>
    @endif
</main>

<script type="application/json" id="mapa-dados">@json($places)</script>
@endsection

@push('after')
    @if ($places !== [])
        <script src="{{ asset('diretorio/leaflet/leaflet.js') }}" defer></script>
        <script src="{{ asset('diretorio/mapa.js') }}?v={{ filemtime(public_path('diretorio/mapa.js')) }}" defer></script>
    @endif
@endpush
