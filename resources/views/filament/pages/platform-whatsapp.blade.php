<x-filament-panels::page>
    @if ($instance === null)
        <x-filament::section>
            <p>
                Defina a variável <code>EVOLUTION_PLATFORM_INSTANCE</code> no Coolify com o nome da instância da agência
                (pode ser uma que já existe na sua Evolution) e faça o redeploy.
            </p>
            <p class="mt-2 text-sm text-gray-500">
                Sem ela, os avisos às profissionais (mensalidade, atraso, novos agendamentos) saem só por e-mail.
            </p>
        </x-filament::section>
    @else
        <div @if ($state === 'connecting') wire:poll.5s="refreshState" @endif class="grid gap-6 lg:grid-cols-2">
            <x-filament::section heading="Conexão">
                <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                    <dt class="text-gray-500">Instância</dt>
                    <dd class="font-mono">{{ $instance }}</dd>
                    <dt class="text-gray-500">Situação</dt>
                    <dd>
                        <x-filament::badge :color="$state === 'open' ? 'success' : ($state === 'connecting' ? 'warning' : 'danger')">
                            {{ $this->stateLabel() }}
                        </x-filament::badge>
                    </dd>
                </dl>

                @if ($error)
                    <p class="mt-3 text-sm text-danger-600">{{ $error }}</p>
                @endif

                @if ($state !== 'open')
                    @if ($qr)
                        <div class="mt-4 inline-block rounded-lg bg-white p-3">
                            <img src="{{ $qr }}" alt="QR code do WhatsApp da agência" class="h-56 w-56">
                        </div>
                        <p class="mt-2 text-sm text-gray-500">
                            No celular da agência: WhatsApp › Aparelhos conectados › Conectar um aparelho.
                            @if ($pairingCode)
                                Ou use o código <strong class="font-mono">{{ $pairingCode }}</strong>.
                            @endif
                        </p>
                    @endif

                    <div class="mt-4 flex gap-2">
                        <x-filament::button wire:click="connect">{{ $qr ? 'Gerar outro QR code' : 'Conectar' }}</x-filament::button>
                        <x-filament::button color="gray" wire:click="refreshState">Atualizar</x-filament::button>
                    </div>
                @endif
            </x-filament::section>

            <x-filament::section heading="Mensagem de teste">
                <form wire:submit="sendTest" class="flex items-end gap-2">
                    <div class="flex-1">
                        <label for="test-phone" class="text-sm font-medium">Número com DDD</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="test-phone" type="tel" wire:model="testPhone" placeholder="11987654321" />
                        </x-filament::input.wrapper>
                    </div>
                    <x-filament::button type="submit" :disabled="$state !== 'open'">Enviar</x-filament::button>
                </form>
                <p class="mt-3 text-sm text-gray-500">
                    O aviso de mensalidade paga vai para <code>PLATFORM_ADMIN_WHATSAPP</code> e para o e-mail de cada super admin.
                </p>
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>
