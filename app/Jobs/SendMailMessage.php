<?php

namespace App\Jobs;

use App\Enums\MessageStatus;
use App\Mail\NoticeMail;
use App\Models\MessageLog;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Envia por e-mail uma mensagem registrada em message_logs. */
final class SendMailMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $logId)
    {
        $this->onQueue('messages');
    }

    public function handle(): void
    {
        $log = MessageLog::query()->find($this->logId);

        if ($log === null || $log->status !== MessageStatus::Queued) {
            return;
        }

        $log->increment('attempts');

        Mail::to($log->recipient)->send(new NoticeMail(
            subjectLine: (string) $log->subject_line,
            body: $log->body,
            actionUrl: $log->action_url,
            brand: $log->tenant?->name,
        ));

        $log->forceFill(['status' => MessageStatus::Sent, 'sent_at' => CarbonImmutable::now(), 'error' => null])->save();
    }

    public function failed(?Throwable $e): void
    {
        MessageLog::query()
            ->whereKey($this->logId)
            ->where('status', MessageStatus::Queued->value)
            ->update(['status' => MessageStatus::Failed->value, 'error' => mb_substr($e?->getMessage() ?? 'Falha no envio', 0, 1000)]);
    }
}
