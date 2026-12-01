@extends('layouts.directory')

@section('title', 'Avaliar '.$listing->title.' · Diretório')
@section('robots', 'noindex,nofollow')

@section('content')
<main id="conteudo" class="wrap">
    <nav class="crumbs" aria-label="Você está em">
        <a href="{{ route('directory.home') }}">Início</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('directory.show', $listing->slug) }}">{{ $listing->title }}</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">Avaliar</span>
    </nav>

    <section class="review-form">
        @if (! $allowed)
            <h1>Link de avaliação indisponível</h1>
            <p class="muted">Este link já foi usado, venceu ({{ \App\Models\DirectoryReview::WINDOW_DAYS }} dias depois do atendimento) ou o atendimento ainda não foi concluído.</p>
            <a class="btn btn--ghost" href="{{ route('directory.show', $listing->slug) }}" style="margin-top:1rem">Ver o perfil</a>
        @else
            <h1>Como foi o atendimento com {{ $listing->title }}?</h1>
            <p class="muted">Sua avaliação aparece no perfil com o seu primeiro nome, depois da conferência da equipe.</p>

            <form method="POST" action="{{ route('directory.review.store', [$listing->slug, $token]) }}">
                @csrf
                <fieldset style="border:0;padding:0;margin:0">
                    <legend class="sr">Nota</legend>
                    <div class="star-input">
                        @for ($n = 5; $n >= 1; $n--)
                            <input type="radio" id="nota-{{ $n }}" name="rating" value="{{ $n }}" @checked((int) old('rating') === $n) required>
                            <label for="nota-{{ $n }}" title="{{ $n }} {{ $n === 1 ? 'estrela' : 'estrelas' }}">★<span class="sr">{{ $n }} {{ $n === 1 ? 'estrela' : 'estrelas' }}</span></label>
                        @endfor
                    </div>
                </fieldset>
                @error('rating')<p class="field-error">{{ $message }}</p>@enderror

                <label for="comment"><strong>Comentário</strong> <span class="muted">(opcional)</span></label>
                <textarea id="comment" name="comment" maxlength="1000" placeholder="Conte como foi, sem dados pessoais.">{{ old('comment') }}</textarea>
                @error('comment')<p class="field-error">{{ $message }}</p>@enderror

                <button type="submit" class="btn btn--wa">Enviar avaliação</button>
            </form>
        @endif
    </section>
</main>
@endsection
