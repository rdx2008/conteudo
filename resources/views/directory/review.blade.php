@extends('layouts.directory')

@section('title', __('Avaliar').' '.$listing->title.' · '.__('Anúncios'))
@section('robots', 'noindex,nofollow')

@section('content')
<main id="conteudo" class="wrap">
    <nav class="crumbs" aria-label="{{ __('Você está em') }}">
        <a href="{{ route('directory.home') }}">{{ __('Início') }}</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('directory.show', $listing->slug) }}">{{ $listing->title }}</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ __('Avaliar') }}</span>
    </nav>

    <section class="review-form">
        @if (! $allowed)
            <h1>{{ __('Link de avaliação indisponível') }}</h1>
            <p class="muted">{{ __('Este link já foi usado, venceu (:dias dias depois do atendimento) ou o atendimento ainda não foi concluído.', ['dias' => \App\Models\DirectoryReview::WINDOW_DAYS]) }}</p>
            <a class="btn btn--ghost" href="{{ route('directory.show', $listing->slug) }}" style="margin-top:1rem">{{ __('Ver o perfil') }}</a>
        @else
            <h1>{{ __('Como foi o atendimento com :nome?', ['nome' => $listing->title]) }}</h1>
            <p class="muted">{{ __('Sua avaliação aparece no perfil com o seu primeiro nome, depois da conferência da equipe.') }}</p>

            <form method="POST" action="{{ route('directory.review.store', [$listing->slug, $token]) }}">
                @csrf
                <fieldset style="border:0;padding:0;margin:0">
                    <legend class="sr">{{ __('Nota') }}</legend>
                    <div class="star-input">
                        @for ($n = 5; $n >= 1; $n--)
                            <input type="radio" id="nota-{{ $n }}" name="rating" value="{{ $n }}" @checked((int) old('rating') === $n) required>
                            <label for="nota-{{ $n }}" title="{{ $n }} {{ $n === 1 ? __('estrela') : __('estrelas') }}">★<span class="sr">{{ $n }} {{ $n === 1 ? __('estrela') : __('estrelas') }}</span></label>
                        @endfor
                    </div>
                </fieldset>
                @error('rating')<p class="field-error">{{ $message }}</p>@enderror

                <label for="comment"><strong>{{ __('Comentário') }}</strong> <span class="muted">{{ __('(opcional)') }}</span></label>
                <textarea id="comment" name="comment" maxlength="1000" placeholder="{{ __('Conte como foi, sem dados pessoais.') }}">{{ old('comment') }}</textarea>
                @error('comment')<p class="field-error">{{ $message }}</p>@enderror

                <button type="submit" class="btn btn--wa">{{ __('Enviar avaliação') }}</button>
            </form>
        @endif
    </section>
</main>
@endsection
