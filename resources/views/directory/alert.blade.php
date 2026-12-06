@extends('layouts.directory')

@section('title', __('Aviso de disponibilidade').' · '.__('Anúncios'))
@section('robots', 'noindex,nofollow')

@section('content')
<main id="conteudo" class="wrap">
    <section class="review-form alert-page">
        <div class="alert-page__icon" aria-hidden="true">🔔</div>
        @switch($state)
            @case('confirm')
                <h1>{{ __('Confirmar o aviso') }}</h1>
                <p class="muted">{!! __('Você recebe uma mensagem no WhatsApp quando :nome ligar “Disponível agora”. No máximo um aviso a cada :h horas.', ['nome' => '<strong>'.e($listing->title).'</strong>', 'h' => \App\Domains\Directory\AvailabilityAlerts::COOLDOWN_HOURS]) !!}</p>
                <form method="POST" action="{{ route('directory.alerts.confirm.store', $alert->token) }}">
                    @csrf
                    <button type="submit" class="btn btn--wa">{{ __('Quero receber o aviso') }}</button>
                </form>
                @break
            @case('confirmed')
                <h1>{{ __('Pronto, aviso ligado') }}</h1>
                <p class="muted">{!! __('Quando :nome estiver disponível, você recebe uma mensagem no WhatsApp. Cada mensagem traz um link para parar os avisos.', ['nome' => '<strong>'.e($listing->title).'</strong>']) !!}</p>
                <a class="btn btn--book" href="{{ route('directory.show', $listing->slug) }}">{{ __('Ver o perfil') }}</a>
                @break
            @case('ask')
                <h1>{{ __('Parar os avisos') }}</h1>
                <p class="muted">{!! __('Você recebe avisos quando :nome está disponível.', ['nome' => '<strong>'.e($listing->title).'</strong>']) !!}</p>
                <form method="POST" action="{{ route('directory.alerts.stop.all', $alert->token) }}">
                    @csrf
                    <button type="submit" class="btn btn--book">{{ __('Parar os avisos deste anúncio') }}</button>
                    <button type="submit" name="all" value="1" class="btn btn--ghost alert-page__all">{{ __('Parar todos os avisos para este número') }}</button>
                </form>
                @break
            @case('stopped')
                <h1>{{ __('Avisos desligados') }}</h1>
                <p class="muted">{{ ($all ?? false) ? __('Você não recebe mais nenhum aviso de disponibilidade.') : __('Você não recebe mais avisos deste anúncio.') }} {{ __('Seu número foi apagado da lista.') }}</p>
                <a class="btn btn--ghost" href="{{ route('directory.home') }}">{{ __('Ver os anúncios') }}</a>
                @break
            @default
                <h1>{{ __('Nenhum aviso ativo') }}</h1>
                <p class="muted">{{ __('Este link já foi usado ou o aviso foi desligado.') }}</p>
                <a class="btn btn--ghost" href="{{ route('directory.home') }}">{{ __('Ver os anúncios') }}</a>
        @endswitch
    </section>
</main>
@endsection
