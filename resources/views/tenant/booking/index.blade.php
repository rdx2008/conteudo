@extends('layouts.estudio')

@section('title', 'Agendar · '.$tenant->name)

@php
    $money = fn (int $cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
    $step = $service === null ? 1 : ($time === null ? 2 : 3);
@endphp

@section('content')
    <main class="mx-auto max-w-2xl px-5 py-10 sm:py-16">
        <a href="{{ route('tenant.site') }}" class="text-sm text-ink-muted underline underline-offset-4">← {{ $tenant->name }}</a>
        <h1 class="mt-4 font-display text-4xl font-semibold sm:text-5xl">Agendar horário</h1>

        <ol class="mt-6 flex gap-2 text-xs font-semibold uppercase tracking-widest" aria-label="Etapas">
            @foreach (['Serviço', 'Data e hora', 'Seus dados'] as $i => $label)
                <li @class([
                    'rounded-full px-3 py-1',
                    'bg-accent text-accent-ink' => $step === $i + 1,
                    'bg-surface-raised text-ink-muted border border-line' => $step !== $i + 1,
                ]) @if ($step === $i + 1) aria-current="step" @endif>{{ $i + 1 }}. {{ $label }}</li>
            @endforeach
        </ol>

        @if ($errors->any())
            <div class="mt-6 rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm" role="alert">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        {{-- 1. Serviço --}}
        <section class="mt-8" aria-labelledby="passo-servico">
            <h2 id="passo-servico" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Serviço</h2>

            <div class="grid gap-3">
                @forelse ($services as $item)
                    <a href="{{ route('booking.index', ['servico' => $item->id]) }}#passo-data"
                       @class([
                           'flex items-center justify-between rounded-2xl border px-5 py-4 transition',
                           'border-accent bg-accent/10' => $service?->id === $item->id,
                           'border-line bg-surface-raised hover:border-accent' => $service?->id !== $item->id,
                       ])
                       @if ($service?->id === $item->id) aria-current="true" @endif>
                        <span>
                            <span class="block font-medium">{{ $item->name }}</span>
                            <span class="text-sm text-ink-muted">{{ $item->duration_minutes }} min</span>
                        </span>
                        <span class="font-medium tabular-nums">{{ $money($item->price_cents) }}</span>
                    </a>
                @empty
                    <p class="text-ink-muted">Nenhum serviço disponível para agendamento no momento.</p>
                @endforelse
            </div>
        </section>

        {{-- 2. Data e hora --}}
        @if ($service !== null)
            <section class="mt-10" aria-labelledby="passo-data">
                <h2 id="passo-data" class="mb-3 scroll-mt-4 text-sm font-semibold uppercase tracking-widest text-accent">Data</h2>

                <div class="-mx-5 flex gap-2 overflow-x-auto px-5 pb-2">
                    @foreach ($days as $day)
                        <a href="{{ route('booking.index', ['servico' => $service->id, 'data' => $day['date']]) }}#horarios"
                           @class([
                               'flex min-w-16 flex-col items-center rounded-xl border px-3 py-2 text-sm',
                               'border-accent bg-accent text-accent-ink' => $date === $day['date'],
                               'border-line bg-surface-raised hover:border-accent' => $date !== $day['date'],
                           ])
                           @if ($date === $day['date']) aria-current="date" @endif>
                            <span class="text-xs uppercase">{{ $day['weekday'] }}</span>
                            <span class="font-semibold tabular-nums">{{ $day['label'] }}</span>
                        </a>
                    @endforeach
                </div>

                @if ($date !== null)
                    <h3 id="horarios" class="mb-3 mt-6 scroll-mt-4 text-sm font-semibold uppercase tracking-widest text-accent">Horário · {{ $dateLabel }}</h3>

                    @if ($slots === [])
                        <p class="rounded-xl border border-line bg-surface-raised px-4 py-3 text-ink-muted">Sem horários livres neste dia. Tente outra data ou entre na lista de espera.</p>

                        <form method="POST" action="{{ route('booking.waitlist') }}" class="mt-4 space-y-3 rounded-2xl border border-line bg-surface-raised p-5" aria-labelledby="espera-titulo">
                            @csrf
                            <input type="hidden" name="service_id" value="{{ $service->id }}">
                            <input type="hidden" name="date" value="{{ $date }}">
                            <div class="absolute -left-[9999px]" aria-hidden="true">
                                <label>Não preencha <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                            </div>
                            <h4 id="espera-titulo" class="font-display text-xl font-semibold">Avise-me se abrir um horário</h4>
                            <p class="text-sm text-ink-muted">Se alguém desmarcar {{ $dateLabel }}, você recebe um aviso com o link para reservar.</p>
                            @if ($customer)
                                <p class="text-sm text-ink-muted">Aviso para <strong class="text-ink">{{ $customer->name }}</strong> ({{ $customer->email }}).</p>
                            @else
                                @foreach ([['name', 'Nome', 'text', 'name'], ['email', 'E-mail', 'email', 'email'], ['phone', 'WhatsApp', 'tel', 'tel']] as [$field, $label, $type, $autocomplete])
                                    <div class="space-y-1">
                                        <label for="espera-{{ $field }}" class="text-sm font-medium">{{ $label }}</label>
                                        <input id="espera-{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field) }}" required autocomplete="{{ $autocomplete }}"
                                               class="w-full rounded-lg border border-line bg-surface px-3 py-2.5 outline-none focus:border-accent">
                                    </div>
                                @endforeach
                                <p class="text-xs text-ink-muted">Ao informar o WhatsApp, você aceita receber por ele este aviso e os dos seus horários. Dá para recusar em Minha conta.</p>
                            @endif
                            <button type="submit" class="w-full rounded-lg border border-accent px-4 py-3 font-semibold text-accent hover:bg-accent/10">Entrar na lista de espera</button>
                        </form>
                    @else
                        <div class="grid grid-cols-4 gap-2 sm:grid-cols-6">
                            @foreach ($slots as $slot)
                                <a href="{{ route('booking.index', ['servico' => $service->id, 'data' => $date, 'hora' => $slot]) }}#passo-dados"
                                   @class([
                                       'rounded-lg border py-2 text-center font-medium tabular-nums',
                                       'border-accent bg-accent text-accent-ink' => $time === $slot,
                                       'border-line bg-surface-raised hover:border-accent' => $time !== $slot,
                                   ])
                                   @if ($time === $slot) aria-current="time" @endif>{{ $slot }}</a>
                            @endforeach
                        </div>
                    @endif
                @endif
            </section>
        @endif

        {{-- 3. Dados --}}
        @if ($time !== null && $service->is_video && (! $customer || $creditMinutes < $service->duration_minutes))
            <section class="mt-10 rounded-2xl border border-accent bg-accent/10 p-5" aria-labelledby="passo-dados">
                <h2 id="passo-dados" class="font-display text-2xl font-semibold">Vídeo chamada usa minutos</h2>
                @if (! $customer)
                    <p class="mt-2 text-sm">Entre na sua conta para agendar com os seus minutos.</p>
                    <a href="{{ route('account.login') }}" class="mt-4 inline-block rounded-lg bg-accent px-5 py-3 font-semibold text-accent-ink">Entrar</a>
                @else
                    <p class="mt-2 text-sm">Você tem {{ $creditMinutes }} min e esta sessão usa {{ $service->duration_minutes }} min.</p>
                    <a href="{{ route('video.index') }}" class="mt-4 inline-block rounded-lg bg-accent px-5 py-3 font-semibold text-accent-ink">Comprar minutos</a>
                @endif
            </section>
        @elseif ($time !== null)
            <section class="mt-10" aria-labelledby="passo-dados">
                <h2 id="passo-dados" class="mb-3 scroll-mt-4 text-sm font-semibold uppercase tracking-widest text-accent">Seus dados</h2>

                <form method="POST" action="{{ route('booking.store') }}" class="space-y-4 rounded-2xl border border-line bg-surface-raised p-5">
                    @csrf
                    <input type="hidden" name="service_id" value="{{ $service->id }}">
                    <input type="hidden" name="date" value="{{ $date }}">
                    <input type="hidden" name="time" value="{{ $time }}">

                    <div class="absolute -left-[9999px]" aria-hidden="true">
                        <label>Não preencha <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                    </div>

                    <p class="text-sm">
                        <strong>{{ $service->name }}</strong> · {{ $dateLabel }} às <strong class="tabular-nums">{{ $time }}</strong>
                        · {{ $money($service->price_cents) }}
                    </p>

                    @if ($customer)
                        <p class="text-sm text-ink-muted">Agendando como <strong class="text-ink">{{ $customer->name }}</strong> ({{ $customer->email }}).</p>
                        @if ($service->is_video)
                            <input type="hidden" name="use_credit" value="1">
                            <p class="rounded-lg border border-accent bg-accent/10 px-3 py-2.5 text-sm">Vídeo chamada: usa {{ $service->duration_minutes }} dos seus {{ $creditMinutes }} min. O que não for usado volta para a carteira.</p>
                        @elseif ($creditMinutes >= $service->duration_minutes)
                            <label class="flex items-start gap-2 rounded-lg border border-accent bg-accent/10 px-3 py-2.5 text-sm">
                                <input type="checkbox" name="use_credit" value="1" class="mt-0.5" @checked(old('use_credit', true))>
                                <span>Usar meus créditos ({{ rtrim(rtrim(number_format($creditMinutes / 60, 1, ',', ''), '0'), ',') }} h disponíveis). Não precisa pagar.</span>
                            </label>
                        @elseif ($creditMinutes > 0)
                            <p class="text-xs text-ink-muted">Seu saldo de créditos não cobre este serviço.</p>
                        @endif
                    @endif

                    @foreach ($customer ? [] : [
                        ['name', 'Nome', 'text', 'name'],
                        ['email', 'E-mail', 'email', 'email'],
                        ['phone', 'WhatsApp', 'tel', 'tel'],
                    ] as [$field, $label, $type, $autocomplete])
                        <div class="space-y-1">
                            <label for="{{ $field }}" class="text-sm font-medium">{{ $label }}</label>
                            <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field) }}" required
                                   autocomplete="{{ $autocomplete }}"
                                   @error($field) aria-invalid="true" aria-describedby="{{ $field }}-erro" @enderror
                                   class="w-full rounded-lg border border-line bg-surface px-3 py-2.5 outline-none focus:border-accent">
                            @error($field)
                                <p id="{{ $field }}-erro" class="text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                    @unless ($customer)
                        <p class="text-xs text-ink-muted">Ao informar o WhatsApp, você aceita receber por ele os avisos dos seus horários e compras. Dá para recusar a qualquer momento em Minha conta.</p>
                    @endunless

                    <div class="space-y-1">
                        <label for="notes" class="text-sm font-medium">Observações <span class="text-ink-muted">(opcional)</span></label>
                        <textarea id="notes" name="notes" rows="3" class="w-full rounded-lg border border-line bg-surface px-3 py-2.5 outline-none focus:border-accent">{{ old('notes') }}</textarea>
                    </div>

                    @if ($depositCents)
                        {{-- Sinal opcional: a cliente escolhe. "Pagar no atendimento" é o padrão. --}}
                        <fieldset class="space-y-2">
                            <legend class="text-sm font-medium">Como prefere pagar?</legend>
                            @foreach ([
                                ['later', 'No dia do atendimento', 'Sem pagar nada agora.'],
                                ['deposit', 'Sinal de '.$money($depositCents).' agora', 'Garante o horário. O restante ('.$money($service->price_cents - $depositCents).') você paga no dia.'],
                                ['full', 'Tudo agora ('.$money($service->price_cents).')', 'Pix ou cartão, e no dia é só chegar.'],
                            ] as [$value, $label, $hint])
                                <label class="flex items-start gap-3 rounded-lg border border-line px-3 py-2.5 text-sm has-[:checked]:border-accent has-[:checked]:bg-accent/10">
                                    <input type="radio" name="pay_now" value="{{ $value }}" class="mt-1" @checked(old('pay_now', 'later') === $value)>
                                    <span><strong class="block">{{ $label }}</strong><span class="text-ink-muted">{{ $hint }}</span></span>
                                </label>
                            @endforeach
                            @if ($customer && $creditMinutes >= $service->duration_minutes)
                                <p class="text-xs text-ink-muted">Usando os créditos, não há nada a pagar.</p>
                            @endif
                        </fieldset>
                    @endif

                    <button type="submit" class="w-full rounded-lg bg-accent px-4 py-3 font-semibold text-accent-ink">Confirmar agendamento</button>
                    <p class="text-xs text-ink-muted">Você recebe um link para acompanhar, remarcar ou cancelar.</p>
                    @unless ($customer)
                        <p class="text-xs text-ink-muted">Tem créditos? <a href="{{ route('account.login') }}" class="underline underline-offset-4">Entre na sua conta</a> para usar.</p>
                    @endunless
                </form>
            </section>
        @endif
    </main>
@endsection
