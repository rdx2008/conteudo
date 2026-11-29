<?php

namespace App\Jobs;

use App\Domains\Messaging\Evolution\EvolutionClient;
use App\Domains\Messaging\Evolution\EvolutionException;
use App\Domains\Messaging\Messenger;
use App\Enums\MessageStatus;
use App\Models\MessageLog;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Throwable;

/**
 * Envia uma mensagem de WhatsApp registrada em message_logs.
 *
 * Limite de envios por minuto por instância (rate limiter "whatsapp"),
 * para o número não ser bloqueado. Falha temporária tenta de novo;
 * recusa definitiva (número inexistente) cai direto para o e-mail.
 */
final class SendWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public int $maxExceptions = 4;

    public function __construct(
        public readonly int $logId,
        public readonly string $instance,
    ) {
        $this->onQueue('messages');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new RateLimited('whatsapp')];
    }

    public function retryUntil(): DateTimeInterface
    {
        return CarbonImmutable::now()->addHours(6);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(EvolutionClient $client, Messenger $messenger): void
    {
        $log = MessageLog::query()->find($this->logId);

        if ($log === null || $log->status !== MessageStatus::Queued) {
            return;
        }

        $log->increment('attempts');

        try {
            $client->sendText($this->instance, $log->recipient, $log->body);
        } catch (EvolutionException $e) {
            $log->forceFill(['error' => $e->getMessage()])->save();

            // 400/404: número sem WhatsApp ou instância inexistente. Não adianta repetir.
            if (in_array($e->status, [400, 404], true)) {
                $this->giveUp($log, $messenger, $e->getMessage());

                return;
            }

            throw $e;
        }

        $log->forceFill(['status' => MessageStatus::Sent, 'sent_at' => CarbonImmutable::now(), 'error' => null])->save();
    }

    public function failed(?Throwable $e): void
    {
        $log = MessageLog::query()->find($this->logId);

        if ($log !== null && $log->status === MessageStatus::Queued) {
            $this->giveUp($log, app(Messenger::class), $e?->getMessage() ?? 'Falha no envio');
        }
    }

    private function giveUp(MessageLog $log, Messenger $messenger, string $error): void
    {
        $log->forceFill(['status' => MessageStatus::Failed, 'error' => mb_substr($error, 0, 1000)])->save();
        $messenger->fallbackToMail($log);
    }
}
