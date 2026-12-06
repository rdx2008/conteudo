@extends('layouts.directory')

@section('title', __('Perto de mim').' · '.__('Anúncios'))
@section('description', __('Veja no mapa as profissionais de massagem perto de você. Mostramos só o bairro de cada uma.'))
@section('canonical', route('directory.map'))

@push('head')
    <link rel="stylesheet" href="{{ asset('diretorio/leaflet/leaflet.css') }}">
    <link rel="stylesheet" href="{{ asset('diretorio/mapa.css') }}?v={{ filemtime(public_path('diretorio/mapa.css')) }}">
@endpush

@section('content')
<main id="conteudo" class="mp">
    <section class="mp-top wrap">
        <div>
            <p class="mp-kicker">{{ __('Perto de mim') }}</p>
            <h1 class="mp-title">{!! __('Quem atende <em>perto de você</em>') !!}</h1>
            <p class="mp-safe">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/></svg>
                {{ __('Mostramos só o bairro de cada profissional. Não salvamos a sua localização.') }}
            </p>
        </div>
        <button type="button" class="mp-locate" data-locate>
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="3.5"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="8"/></svg>
            {{ __('Usar minha localização') }}
        </button>
    </section>

    @if ($places !== [])
        {{-- Filtros: tudo no navegador, sem recarregar a página. --}}
        <form class="mp-filters wrap" data-filters role="search" aria-label="{{ __('Filtrar profissionais') }}" onsubmit="return false">
            <div class="mp-f-row">
                <label class="mp-search">
                    <span class="sr">{{ __('Buscar por nome ou bairro') }}</span>
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <input type="search" name="q" placeholder="{{ __('Nome ou bairro') }}" autocomplete="off">
                </label>
                <button type="button" class="mp-more" data-more aria-expanded="false" aria-controls="mp-f-panel">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
                    {{ __('Filtros') }} <span class="mp-badge" data-badge hidden></span>
                </button>
                <label class="mp-sort"><span class="sr">{{ __('Ordenar') }}</span>
                    <select name="sort">
                        <option value="relevance">{{ __('Destaques primeiro') }}</option>
                        <option value="distance">{{ __('Mais perto') }}</option>
                        <option value="price">{{ __('Menor preço') }}</option>
                        <option value="rating">{{ __('Melhor avaliadas') }}</option>
                    </select>
                </label>
            </div>
            <div class="mp-chips" role="group" aria-label="{{ __('Filtros rápidos') }}">
                <label class="mp-chip"><input type="checkbox" name="now"> {{ __('Disponível agora') }}</label>
                <label class="mp-chip"><input type="checkbox" name="verified"> {{ __('Verificadas') }}</label>
                <label class="mp-chip"><input type="checkbox" name="rated"> {{ __('Nota 4,5 ou mais') }}</label>
                <label class="mp-chip"><input type="checkbox" name="area" checked> {{ __('Só o que aparece no mapa') }}</label>
            </div>
            <div class="mp-panel" id="mp-f-panel" data-panel hidden>
                <label>{{ __('Tipo de massagem') }}
                    <select name="type"><option value="">{{ __('Todos') }}</option>
                        @foreach ($types as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach
                    </select>
                </label>
                <label>{{ __('Valor') }}
                    <select name="price"><option value="">{{ __('Qualquer valor') }}</option>
                        @foreach ($priceRanges as $key => [$label, $min, $max])<option value="{{ $min }}-{{ $max ?? '' }}">{{ __($label) }}</option>@endforeach
                    </select>
                </label>
                <label>{{ __('Onde atende') }}
                    <select name="where"><option value="">{{ __('Qualquer lugar') }}</option>
                        @foreach ($locations as $key => $label)<option value="{{ $key }}">{{ __($label) }}</option>@endforeach
                    </select>
                </label>
                <label>{{ __('Distância') }}
                    <select name="radius" data-radius><option value="">{{ __('Qualquer distância') }}</option>
                        <option value="2">{{ __('Até 2 km') }}</option><option value="5">{{ __('Até 5 km') }}</option><option value="10">{{ __('Até 10 km') }}</option><option value="25">{{ __('Até 25 km') }}</option>
                    </select>
                </label>
                <button type="button" class="mp-clear" data-clear>{{ __('Limpar filtros') }}</button>
            </div>
        </form>
    @endif

    <p class="mp-msg wrap" data-msg role="status" aria-live="polite" hidden></p>

    @if ($places === [])
        <section class="mp-empty wrap">
            <h2>{{ __('Nenhuma profissional no mapa ainda') }}</h2>
            <p><a href="{{ route('directory.home') }}">{{ __('Ver todos os anúncios por cidade') }}</a></p>
        </section>
    @else
        <section class="mp-grid wrap">
            <div class="mp-map" data-map aria-label="{{ __('Mapa com os bairros onde há profissionais') }}" role="region"></div>
            <div class="mp-side">
                <p class="mp-count" data-count aria-live="polite"></p>
                <ul class="mp-list" data-list></ul>
                <button type="button" class="mp-showmore" data-showmore hidden>{{ __('Mostrar mais') }}</button>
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
