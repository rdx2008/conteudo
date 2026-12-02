<?php

namespace App\Domains\Messaging;

use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Jobs\SendMailMessage;
use App\Jobs\SendWhatsAppMessage;
use App\Models\MessageLog;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Porta de saída de todas as mensagens (escopo T14 e seção 13).
 *
 * WhatsApp quando há instância e telefone válido; senão e-mail; senão
 * fica registrado como não enviado. O envio é sempre em fila, com nova
 * tentativa e limite por minuto. Se o WhatsApp falhar de vez, a mensagem
 * sai por e-mail.
 */
final class Messenger
{
    public function deliver(Outgoing $m): MessageLog
    {
        $number = Phone::whatsapp($m->phone);
        $email = $this->validEmail($m->email);

        if ($m->instance !== null && $m->instance !== '' && $number !== null) {
            $log = $this->log($m, MessageChannel::WhatsApp, $number, ['instance' => $m->instance, 'fallback_email' => $email]);
            $this->dispatch(fn () => SendWhatsAppMessage::dispatch($log->id, $m->instance));

            return $log;
        }

        if ($email !== null) {
            return $this->mail($m, $email);
        }

        return $this->log($m, MessageChannel::WhatsApp, (string) ($m->phone ?? '—'), [
            'status' => MessageStatus::Skipped,
            'error' => $m->instance === null
                ? 'Sem WhatsApp conectado e sem e-mail do destinatário.'
                : 'Telefone inválido para WhatsApp e sem e-mail do destinatário.',
        ]);
    }

    /** Já saiu (ou está na fila) esta mensagem para este assunto? */
    public function alreadySent(Model $subject, string $event, string $audience): bool
    {
        return MessageLog::query()->delivered($subject, $event, $audience)->exists();
    }

    /** WhatsApp falhou de vez: tenta pelo e-mail informado no registro. */
    public function fallbackToMail(MessageLog $failed): void
    {
        if ($failed->fallback_email === null) {
            return;
        }

        $m = new Outgoing(
            event: $failed->event,
            audience: $failed->audience,
            body: $failed->body,
            subjectLine: (string) $failed->subject_line,
            tenantId: $failed->tenant_id,
            email: $failed->fallback_email,
            actionUrl: $failed->action_url,
        );

        $log = $this->mail($m, $failed->fallback_email);

        if ($failed->subject_type !== null) {
            $log->forceFill(['subject_type' => $failed->subject_type, 'subject_id' => $failed->subject_id])->save();
        }
    }

    private function mail(Outgoing $m, string $email): MessageLog
    {
        $log = $this->log($m, MessageChannel::Mail, $email);
        $this->dispatch(fn () => SendMailMessage::dispatch($log->id));

        return $log;
    }

    /** @param  array<string, mixed>  $extra */
    private function log(Outgoing $m, MessageChannel $channel, string $recipient, array $extra = []): MessageLog
    {
        return MessageLog::query()->create([
            'tenant_id' => $m->tenantId,
            'channel' => $channel,
            'event' => $m->event,
            'audience' => $m->audience,
            'recipient' => $recipient,
            'subject_line' => mb_substr($m->subjectLine, 0, 255),
            'body' => $m->body,
            'action_url' => $m->actionUrl,
            'status' => MessageStatus::Queued,
            'subject_type' => $m->subject?->getMorphClass(),
            'subject_id' => $m->subject?->getKey(),
            'campaign_id' => $m->campaignId,
            ...$extra,
        ]);
    }

    /**
     * Com fila assíncrona o dispatch não falha; na fila síncrona (testes,
     * ambiente local) a exceção do envio não pode derrubar quem chamou.
     */
    private function dispatch(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function validEmail(?string $email): ?string
    {
        $email = trim((string) $email);

        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }
}
