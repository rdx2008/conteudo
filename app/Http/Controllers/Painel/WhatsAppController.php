<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Messaging\Evolution\EvolutionClient;
use App\Domains\Messaging\Evolution\EvolutionException;
use App\Domains\Messaging\MessagingSettings;
use App\Domains\Messaging\Messenger;
use App\Domains\Messaging\Outgoing;
use App\Domains\Messaging\Templates;
use App\Domains\Messaging\WhatsAppInstances;
use App\Http\Controllers\Controller;
use App\Models\MessageLog;
use App\Models\MessageTemplate;
use App\Models\WhatsAppInstance;
use App\Support\Phone;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * WhatsApp da profissional (escopo T14 e T15): conexão por QR code,
 * mensagem de teste, preferências, textos editáveis e log de envios.
 */
final class WhatsAppController extends Controller
{
    public function __construct(
        private readonly WhatsAppInstances $instances,
        private readonly CurrentTenant $current,
        private readonly EvolutionClient $client,
    ) {}

    public function index(): Response
    {
        $tenant = $this->current->getOrFail();
        $tz = $tenant->timezone;
        $instance = $this->instances->find($tenant);

        // Só pergunta à Evolution se fazia tempo; a tela consulta de novo sozinha.
        if ($instance !== null && ($instance->checked_at === null || $instance->checked_at->lt(now()->subMinute()))) {
            $instance = $this->instances->refresh($tenant);
        }

        $overrides = MessageTemplate::query()->pluck('body', 'key');

        $templates = collect(Templates::editable())
            ->map(fn (array $t, string $key): array => [
                'key' => $key,
                'label' => $t['label'],
                'audience' => $t['audience'],
                'default' => $t['body'],
                'body' => $overrides[$key] ?? $t['body'],
                'custom' => isset($overrides[$key]),
            ])
            ->values()
            ->all();

        $logs = MessageLog::query()
            ->where('tenant_id', $tenant->id)
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (MessageLog $log): array => [
                'id' => $log->id,
                'when' => $log->created_at?->copy()->setTimezone($tz)->format('d/m H:i'),
                'channel' => $log->channel->getLabel(),
                'event' => Templates::CATALOG[$log->event]['label'] ?? $log->event,
                'audience' => $log->audience,
                'recipient' => $log->channel->value === 'whatsapp' ? Phone::format($log->recipient) : $log->recipient,
                'status' => $log->status->value,
                'statusLabel' => $log->status->getLabel(),
                'tone' => $log->status->tone(),
                'error' => $log->error,
                'body' => $log->body,
            ])
            ->all();

        return Inertia::render('Painel/WhatsApp/Index', [
            'available' => $this->client->configured(),
            'instance' => $this->present($instance),
            'settings' => MessagingSettings::for($tenant)->all(),
            'professionalPhone' => $tenant->whatsapp !== null ? Phone::format($tenant->whatsapp) : null,
            'professionalAlerts' => WhatsAppInstances::platformInstance() !== null,
            'templates' => $templates,
            'variables' => Templates::BOOKING_VARIABLES,
            'logs' => $logs,
        ]);
    }

    /** QR code para conectar (JSON, a tela atualiza a cada poucos segundos). */
    public function qr(): JsonResponse
    {
        $tenant = $this->current->getOrFail();

        try {
            $instance = $this->instances->refresh($tenant);

            if ($instance?->isConnected() === true) {
                return response()->json(['instance' => $this->present($instance), 'qr' => null, 'pairingCode' => null]);
            }

            $result = $this->instances->qr($tenant);
        } catch (EvolutionException $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }

        return response()->json([
            'instance' => $this->present($this->instances->find($tenant)),
            ...$result,
        ]);
    }

    /** Estado atual, sem gerar QR novo. */
    public function status(): JsonResponse
    {
        $instance = $this->instances->refresh($this->current->getOrFail());

        return response()->json(['instance' => $this->present($instance)]);
    }

    public function disconnect(): RedirectResponse
    {
        try {
            $this->instances->disconnect($this->current->getOrFail());
        } catch (EvolutionException $e) {
            return back()->withErrors(['whatsapp' => $e->getMessage()]);
        }

        return back()->with('success', 'WhatsApp desconectado. As mensagens aos clientes passam a sair por e-mail.');
    }

    public function test(Request $request, Messenger $messenger): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']], [], ['phone' => 'telefone']);
        $tenant = $this->current->getOrFail();
        $instance = $this->instances->sendingInstance($tenant);

        if ($instance === null) {
            return back()->withErrors(['phone' => 'Conecte o WhatsApp antes de enviar o teste.']);
        }

        if (Phone::whatsapp($data['phone']) === null) {
            return back()->withErrors(['phone' => 'Informe o número com DDD, por exemplo (11) 98765-4321.']);
        }

        $messenger->deliver(new Outgoing(
            event: 'whatsapp.test',
            audience: 'professional',
            body: Templates::body('whatsapp.test', false),
            subjectLine: Templates::subject('whatsapp.test'),
            tenantId: $tenant->id,
            phone: $data['phone'],
            instance: $instance,
        ));

        return back()->with('success', 'Mensagem de teste enviada. Confira no celular e no histórico abaixo.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(MessagingSettings::RULES);
        MessagingSettings::save($this->current->getOrFail(), $data);

        return back()->with('success', 'Preferências de aviso salvas.');
    }

    public function updateTemplate(Request $request, string $key): RedirectResponse
    {
        abort_unless(isset(Templates::editable()[$key]), 404);

        $data = $request->validate(['body' => ['required', 'string', 'max:1500']], [], ['body' => 'texto']);

        MessageTemplate::query()->updateOrCreate(['key' => $key], ['body' => trim($data['body'])]);

        return back()->with('success', 'Mensagem salva.');
    }

    public function resetTemplate(string $key): RedirectResponse
    {
        abort_unless(isset(Templates::editable()[$key]), 404);

        MessageTemplate::query()->where('key', $key)->delete();

        return back()->with('success', 'Texto padrão restaurado.');
    }

    /** @return array{exists: bool, state: string, label: string, phone: string|null, connectedAt: string|null, error: string|null} */
    private function present(?WhatsAppInstance $instance): array
    {
        $tz = $this->current->getOrFail()->timezone;

        return [
            'exists' => $instance !== null,
            'state' => $instance->state ?? 'close',
            'label' => $instance?->stateLabel() ?? 'Desconectado',
            'phone' => $instance?->phone !== null ? Phone::format($instance->phone) : null,
            'connectedAt' => $instance?->connected_at?->copy()->setTimezone($tz)->format('d/m/Y H:i'),
            'error' => $instance?->last_error,
        ];
    }
}
