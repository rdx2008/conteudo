<?php

namespace App\Models;

use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Registro de cada mensagem (WhatsApp ou e-mail). tenant_id nulo é
 * mensagem da agência. Escrito pela camada de mensagens, que também roda
 * fora do contexto de tenant (rotinas e avisos da plataforma); o painel
 * sempre filtra pelo tenant atual.
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property MessageChannel $channel
 * @property string $event
 * @property string $audience
 * @property string $recipient
 * @property string|null $instance
 * @property string|null $subject_line
 * @property string $body
 * @property string|null $action_url
 * @property string|null $fallback_email
 * @property MessageStatus $status
 * @property string|null $error
 * @property int $attempts
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property Carbon|null $sent_at
 * @property Carbon|null $created_at
 * @property-read Tenant|null $tenant
 */
class MessageLog extends Model
{
    protected $fillable = [
        'tenant_id',
        'campaign_id',
        'channel',
        'event',
        'audience',
        'recipient',
        'instance',
        'subject_line',
        'body',
        'action_url',
        'fallback_email',
        'status',
        'error',
        'attempts',
        'subject_type',
        'subject_id',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'channel' => MessageChannel::class,
            'status' => MessageStatus::class,
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Mensagens da mesma ocasião já enviadas ou na fila (evita repetir).
     *
     * @param  Builder<MessageLog>  $query
     */
    public function scopeDelivered(Builder $query, Model $subject, string $event, string $audience): void
    {
        $query->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->where('event', $event)
            ->where('audience', $audience)
            ->whereIn('status', [MessageStatus::Queued->value, MessageStatus::Sent->value]);
    }
}
