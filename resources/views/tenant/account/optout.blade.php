@extends('layouts.estudio')

@section('title', __('Mensagens').' · '.$tenant->name)

@push('head')
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
    <main class="mx-auto max-w-md px-5 py-16 text-center">
        @if ($done)
            <h1 class="font-display text-3xl font-semibold">{{ __('Pronto, sem mais avisos') }}</h1>
            <p class="mt-3 text-ink-muted">{{ __('Você não vai mais receber mensagens de :nome pelo WhatsApp.', ['nome' => $tenant->name]) }}</p>
        @else
            <h1 class="font-display text-3xl font-semibold">{{ __('Parar de receber avisos?') }}</h1>
            <p class="mt-3 text-ink-muted">{{ __('Você deixa de receber as mensagens de :nome pelo WhatsApp.', ['nome' => $tenant->name]) }}</p>
            <form method="POST" action="{{ request()->getRequestUri() }}" class="mt-6">
                @csrf
                <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">{{ __('Parar de receber') }}</button>
            </form>
        @endif
        <a href="{{ route('tenant.site') }}" class="mt-6 inline-block text-sm underline underline-offset-4">{{ $tenant->name }}</a>
    </main>
@endsection
