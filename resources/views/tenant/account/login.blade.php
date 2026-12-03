@extends('layouts.estudio')

@section('title', 'Minha conta · '.$tenant->name)

@section('content')
    <main class="mx-auto max-w-md px-5 py-10 sm:py-16">
        <a href="{{ route('tenant.site') }}" class="text-sm text-ink-muted underline underline-offset-4">← {{ $tenant->name }}</a>
        <h1 class="mt-4 font-display text-4xl font-semibold">Minha conta</h1>
        <p class="mt-2 text-ink-muted">Sem senha: informe o e-mail que você usou para agendar ou comprar e enviamos um link de acesso.</p>

        @include('tenant.partials.flash')

        <form method="POST" action="{{ route('account.login.send') }}" class="mt-6 space-y-4 rounded-2xl border border-line bg-surface-raised p-5">
            @csrf
            <div class="space-y-1">
                <label for="email" class="text-sm font-medium">E-mail</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email"
                       class="w-full rounded-lg border border-line bg-surface px-3 py-2.5 outline-none focus:border-accent">
            </div>
            <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">Receber link de acesso</button>
        </form>
    </main>
@endsection
