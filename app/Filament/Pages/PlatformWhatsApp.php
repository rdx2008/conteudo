<?php

namespace App\Filament\Pages;

use App\Domains\Messaging\Evolution\EvolutionClient;
use App\Domains\Messaging\Evolution\EvolutionException;
use App\Domains\Messaging\Messenger;
use App\Domains\Messaging\Outgoing;
use App\Domains\Messaging\Templates;
use App\Domains\Messaging\WhatsAppInstances;
use App\Support\Phone;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * WhatsApp da agência (escopo P12 e P13): a instância que avisa as
 * profissionais e o admin. Nome em EVOLUTION_PLATFORM_INSTANCE.
 */
class PlatformWhatsApp extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static string|UnitEnum|null $navigationGroup = 'Comunicação';

    protected static ?string $navigationLabel = 'WhatsApp da agência';

    protected static ?string $title = 'WhatsApp da agência';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.platform-whatsapp';

    public ?string $instance = null;

    public string $state = 'close';

    public ?string $qr = null;

    public ?string $pairingCode = null;

    public ?string $error = null;

    public string $testPhone = '';

    public function mount(): void
    {
        $this->instance = WhatsAppInstances::platformInstance();
        $this->testPhone = (string) config('platform.admin_whatsapp');
        $this->refreshState();
    }

    public function refreshState(): void
    {
        if ($this->instance === null) {
            return;
        }

        try {
            $this->state = app(EvolutionClient::class)->state($this->instance);
            $this->error = null;
        } catch (EvolutionException $e) {
            $this->state = 'close';
            $this->error = $e->isNotFound() ? 'A instância ainda não existe na Evolution. Clique em Conectar para criar.' : $e->getMessage();
        }

        if ($this->state === 'open') {
            $this->qr = null;
            $this->pairingCode = null;
        }
    }

    public function connect(): void
    {
        if ($this->instance === null) {
            return;
        }

        $client = app(EvolutionClient::class);

        try {
            try {
                $result = $client->connect($this->instance);
            } catch (EvolutionException $e) {
                if (! $e->isNotFound()) {
                    throw $e;
                }
                $client->createInstance($this->instance);
                $result = $client->connect($this->instance);
            }
        } catch (EvolutionException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->qr = $result['qr'];
        $this->pairingCode = $result['pairingCode'];
        $this->state = 'connecting';
        $this->error = null;
    }

    public function sendTest(): void
    {
        if ($this->instance === null || Phone::whatsapp($this->testPhone) === null) {
            Notification::make()->title('Informe um número com DDD.')->danger()->send();

            return;
        }

        app(Messenger::class)->deliver(new Outgoing(
            event: 'whatsapp.test',
            audience: 'admin',
            body: Templates::body('whatsapp.test', false),
            subjectLine: Templates::subject('whatsapp.test'),
            phone: $this->testPhone,
            instance: $this->instance,
        ));

        Notification::make()->title('Teste enviado. Confira em Comunicação › Mensagens.')->success()->send();
    }

    public function stateLabel(): string
    {
        return match ($this->state) {
            'open' => 'Conectado',
            'connecting' => 'Aguardando leitura do QR code',
            default => 'Desconectado',
        };
    }
}
