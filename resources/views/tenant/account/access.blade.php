@extends('layouts.estudio')

@section('title', __('Entrando').' · '.$tenant->name)

@push('head')
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
@endpush

@section('content')
    <main class="mx-auto max-w-md px-5 py-16 text-center">
        <h1 class="font-display text-3xl font-semibold">{{ __('Entrando na sua conta…') }}</h1>
        {{-- Toque único: o formulário envia sozinho; o botão fica para quem está sem JavaScript. --}}
        <form method="POST" action="{{ $action }}" id="entrar" class="mt-6">
            @csrf
            <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">{{ __('Entrar') }}</button>
        </form>
    </main>
    <script>document.getElementById('entrar').submit();</script>
@endsection
