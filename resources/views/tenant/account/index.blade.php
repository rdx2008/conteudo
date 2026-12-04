@extends('layouts.estudio')

@section('title', 'Minha conta · '.$tenant->name)

@use('App\Enums\Module')

@php
    $hours = fn (int $minutes) => rtrim(rtrim(number_format($minutes / 60, 1, ',', ''), '0'), ',');
@endphp

@section('content')
    <main class="mx-auto max-w-3xl px-5 py-10 sm:py-16">
        <div class="flex items-center justify-between gap-4">
            <a href="{{ route('tenant.site') }}" class="text-sm text-ink-muted underline underline-offset-4">← {{ $tenant->name }}</a>
            <form method="POST" action="{{ route('account.logout') }}">
                @csrf
                <button type="submit" class="text-sm text-ink-muted underline underline-offset-4">Sair</button>
            </form>
        </div>
        <h1 class="mt-4 font-display text-4xl font-semibold">Olá, {{ $customer->name }}</h1>

        @include('tenant.partials.flash')

        <div class="mt-8 grid gap-4 sm:grid-cols-2">
            <section class="rounded-2xl border border-line bg-surface-raised p-6" aria-labelledby="saldo">
                <h2 id="saldo" class="text-sm font-semibold uppercase tracking-widest text-accent">Créditos</h2>
                <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $hours($balanceMinutes) }} h</p>
                <p class="text-sm text-ink-muted">disponíveis para agendar</p>
                <div class="mt-4 flex flex-wrap gap-2 text-sm">
                    @if ($tenant->hasModule(Module::Scheduling))
                        <a href="{{ route('booking.index') }}" class="rounded-lg bg-accent px-4 py-2 font-semibold text-accent-ink">Agendar</a>
                    @endif
                    @if ($tenant->hasModule(Module::Packages))
                        <a href="{{ route('shop.packages') }}" class="rounded-lg border border-line px-4 py-2">Comprar pacote</a>
                    @endif
                </div>
            </section>

            @if ($tenant->hasModule(Module::Streaming))
                <section class="rounded-2xl border border-line bg-surface-raised p-6" aria-labelledby="video">
                    <h2 id="video" class="text-sm font-semibold uppercase tracking-widest text-accent">Vídeo chamada</h2>
                    <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $videoMinutes }} min</p>
                    <a href="{{ route('video.index') }}" class="mt-4 inline-block rounded-lg border border-line px-4 py-2 text-sm">Comprar minutos ou agendar</a>
                    @foreach ($videoSessions as $vs)
                        <a href="{{ route('room.show', $vs) }}" class="mt-3 block rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-accent-ink">
                            Sala: {{ $vs->scheduled_start->copy()->setTimezone($tz)->translatedFormat('D, d/m') }} às {{ $vs->scheduled_start->copy()->setTimezone($tz)->format('H:i') }}
                        </a>
                    @endforeach
                </section>
            @endif

            @if ($tenant->hasModule(Module::Vip))
                <section class="rounded-2xl border border-line bg-surface-raised p-6" aria-labelledby="vip">
                    <h2 id="vip" class="text-sm font-semibold uppercase tracking-widest text-accent">VIP</h2>
                    @if ($vip)
                        <p class="mt-2 text-2xl font-semibold">{{ $vip->plan->name }}</p>
                        <p class="text-sm text-ink-muted">até {{ $vip->expires_at->copy()->setTimezone($tz)->format('d/m/Y') }}</p>
                        <a href="{{ route('shop.vip') }}" class="mt-4 inline-block rounded-lg border border-line px-4 py-2 text-sm">Renovar</a>
                    @else
                        <p class="mt-2 text-sm text-ink-muted">Você não tem VIP ativo.</p>
                        <a href="{{ route('shop.vip') }}" class="mt-4 inline-block rounded-lg border border-line px-4 py-2 text-sm">Ver planos</a>
                    @endif
                </section>
            @endif
        </div>

        @if ($loyalty)
            {{-- Cartão fidelidade: um selo por atendimento concluído. --}}
            <section class="st-loyal mt-8" aria-labelledby="fidelidade">
                <div class="st-loyal__head">
                    <div>
                        <h2 id="fidelidade" class="text-sm font-semibold uppercase tracking-widest text-accent">Cartão fidelidade</h2>
                        <p class="mt-2 font-display text-2xl font-semibold">
                            @if ($loyalty['stamps'] >= $loyalty['visits'])
                                Cartão completo! Seu presente sai no próximo atendimento.
                            @else
                                Faltam {{ $loyalty['visits'] - $loyalty['stamps'] }} {{ $loyalty['visits'] - $loyalty['stamps'] === 1 ? 'atendimento' : 'atendimentos' }}
                            @endif
                        </p>
                        <p class="text-sm text-ink-muted">A cada {{ $loyalty['visits'] }} atendimentos, você ganha {{ $hours($loyalty['rewardMinutes']) }} h de crédito para usar quando quiser.</p>
                    </div>
                    <span class="st-loyal__count tabular-nums" aria-label="{{ $loyalty['stamps'] }} de {{ $loyalty['visits'] }} selos">{{ $loyalty['stamps'] }}<small>/{{ $loyalty['visits'] }}</small></span>
                </div>
                <ol class="st-loyal__grid" aria-hidden="true">
                    @for ($i = 1; $i <= $loyalty['visits']; $i++)
                        <li class="st-loyal__dot {{ $i <= $loyalty['stamps'] ? 'is-on' : '' }} {{ $i === $loyalty['visits'] ? 'is-gift' : '' }}">
                            @if ($i === $loyalty['visits'])
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="13" rx="2"/><path d="M12 8v13M3 12h18M12 8c-2-3-6-3-6-.5S10 8 12 8zm0 0c2-3 6-3 6-.5S14 8 12 8z"/></svg>
                            @elseif ($i <= $loyalty['stamps'])
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                            @else
                                {{ $i }}
                            @endif
                        </li>
                    @endfor
                </ol>
                @if ($loyalty['rewards'] > 0)
                    <p class="mt-3 text-xs text-ink-muted">Você já completou {{ $loyalty['rewards'] }} {{ $loyalty['rewards'] === 1 ? 'cartão' : 'cartões' }}. O crédito aparece no seu saldo.</p>
                @endif
            </section>
        @endif

        <section class="mt-8" aria-labelledby="proximos">
            <h2 id="proximos" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Próximos agendamentos</h2>
            @forelse ($upcoming as $booking)
                <a href="{{ route('booking.manage', ['token' => $booking->manage_token]) }}" class="mb-2 flex items-center justify-between rounded-xl border border-line bg-surface-raised px-4 py-3 hover:border-accent">
                    <span>
                        <span class="font-medium">{{ $booking->service->name }}</span>
                        <span class="block text-sm text-ink-muted">{{ $booking->starts_at->copy()->setTimezone($tz)->translatedFormat('D, d/m') }} às {{ $booking->starts_at->copy()->setTimezone($tz)->format('H:i') }}</span>
                    </span>
                    <span class="text-sm">{{ $booking->status->label() }}</span>
                </a>
            @empty
                <p class="text-sm text-ink-muted">Nenhum agendamento futuro.</p>
            @endforelse
        </section>

        @if ($packages->isNotEmpty())
            <section class="mt-8" aria-labelledby="pacotes">
                <h2 id="pacotes" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Meus pacotes</h2>
                <ul class="divide-y divide-line rounded-xl border border-line bg-surface-raised">
                    @foreach ($packages as $cp)
                        <li class="flex justify-between px-4 py-3 text-sm">
                            <span>{{ $cp->package->name }} · {{ $cp->credits }} h</span>
                            <span class="text-ink-muted">{{ $cp->expires_at ? 'vale até '.$cp->expires_at->copy()->setTimezone($tz)->format('d/m/Y') : 'sem validade' }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($tenant->hasModule(Module::Vault) && $grants->isNotEmpty())
            <section class="mt-8" aria-labelledby="packs">
                <h2 id="packs" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Meus packs</h2>
                <ul class="grid gap-2 sm:grid-cols-2">
                    @foreach ($grants as $grant)
                        <li>
                            <a href="{{ route('vault.show', $grant->item) }}" class="flex items-center justify-between rounded-xl border border-line bg-surface-raised px-4 py-3 hover:border-accent">
                                <span class="font-medium">{{ $grant->item->title }}</span>
                                @if (in_array($grant->vault_item_id, $favoriteIds, true))
                                    <span aria-label="Favorito">★</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="mt-10 rounded-2xl border border-line bg-surface-raised p-6" aria-labelledby="meus-dados">
            <h2 id="meus-dados" class="text-sm font-semibold uppercase tracking-widest text-accent">Meus dados e privacidade</h2>
            <p class="mt-2 text-sm text-ink-muted">{{ $customer->email }} · {{ $customer->phone }}</p>

            <div class="mt-4 flex flex-wrap items-center gap-3 text-sm">
                <form method="POST" action="{{ route('account.whatsapp') }}">
                    @csrf
                    @if ($customer->whatsapp_opt_out_at)
                        <input type="hidden" name="aceitar" value="1">
                        <button type="submit" class="rounded-lg border border-line px-4 py-2 hover:border-accent">Voltar a receber avisos pelo WhatsApp</button>
                    @else
                        <input type="hidden" name="aceitar" value="0">
                        <button type="submit" class="rounded-lg border border-line px-4 py-2 hover:border-accent">Não quero avisos pelo WhatsApp</button>
                    @endif
                </form>
                <a href="{{ route('account.export') }}" class="rounded-lg border border-line px-4 py-2 hover:border-accent">Baixar meus dados</a>
            </div>

            <details class="mt-6 text-sm">
                <summary class="cursor-pointer text-danger">Excluir minha conta</summary>
                <form method="POST" action="{{ route('account.destroy') }}" class="mt-3 space-y-3">
                    @csrf
                    @method('DELETE')
                    <p class="text-ink-muted">
                        Seus dados pessoais com {{ $tenant->name }} serão removidos. Agendamentos e pagamentos já feitos ficam guardados
                        sem seu nome e contato, pelo prazo que a lei exige. Créditos e pacotes não usados são perdidos.
                    </p>
                    <label class="flex items-start gap-2">
                        <input type="checkbox" name="confirm" value="1" required class="mt-1">
                        Entendo que não dá para desfazer.
                    </label>
                    @error('confirm')
                        <p class="text-danger">{{ $message }}</p>
                    @enderror
                    <button type="submit" class="rounded-lg border border-danger px-4 py-2 font-semibold text-danger">Excluir minha conta</button>
                </form>
            </details>
        </section>
    </main>
@endsection
