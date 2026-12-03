@extends('layouts.estudio')

@section('title', 'Conteúdo para maiores · '.$tenant->name)

@section('content')
    <main class="mx-auto max-w-md px-5 py-10 sm:py-16">
        <a href="{{ route('tenant.site') }}" class="text-sm text-ink-muted underline underline-offset-4">← {{ $tenant->name }}</a>
        <h1 class="mt-4 font-display text-4xl font-semibold">Conteúdo para maiores de 18 anos</h1>
        <p class="mt-2 text-ink-muted">Esta área tem conteúdo adulto. Para continuar, confirme sua idade.</p>

        @include('tenant.partials.flash')

        <form method="POST" action="{{ route('vault.age') }}" class="mt-6 space-y-4 rounded-2xl border border-line bg-surface-raised p-5">
            @csrf
            <input type="hidden" name="para" value="{{ $next }}">
            <div class="space-y-1">
                <label for="birthdate" class="text-sm font-medium">Data de nascimento</label>
                <input id="birthdate" name="birthdate" type="date" value="{{ old('birthdate') }}" required max="{{ now()->subYears(18)->toDateString() }}"
                       class="w-full rounded-lg border border-line bg-surface px-3 py-2.5 outline-none focus:border-accent">
            </div>
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="accept" value="1" required class="mt-1">
                <span>Declaro que tenho 18 anos ou mais, que é legal ver conteúdo adulto onde estou e que não vou copiar nem compartilhar o conteúdo.</span>
            </label>
            <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">Entrar</button>
            <a href="{{ route('tenant.site') }}" class="block text-center text-sm text-ink-muted underline underline-offset-4">Sair</a>
        </form>
    </main>
@endsection
