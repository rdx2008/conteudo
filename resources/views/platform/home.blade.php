@extends('layouts.public')

@section('title', config('app.name'))

@section('content')
    <main class="mx-auto flex min-h-screen max-w-3xl flex-col justify-center gap-6 px-6 py-16">
        <p class="text-sm font-semibold uppercase tracking-widest text-accent">Plataforma para profissionais</p>
        <h1 class="font-display text-5xl font-semibold leading-tight">Agenda, pagamentos e presença online em um só lugar.</h1>
        <p class="text-lg text-ink-muted">
            Agendamento com pré-pagamento, pacotes de crédito, planos VIP, conteúdo digital,
            vídeo chamada e site próprio.
        </p>
        <div>
            <a href="{{ route('platform.signup') }}" class="inline-block rounded-lg bg-accent px-6 py-3 font-semibold text-accent-ink">Quero ser profissional</a>
        </div>
    </main>
@endsection
