<?php

namespace App\Domains\Messaging;

use Illuminate\Database\Eloquent\Model;

/**
 * Uma mensagem pronta para sair. O Messenger escolhe o canal.
 */
final readonly class Outgoing
{
    public function __construct(
        public string $event,
        public string $audience,
        public string $body,
        public string $subjectLine,
        public ?int $tenantId = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $instance = null,
        public ?string $actionUrl = null,
        public ?Model $subject = null,
        public ?int $campaignId = null,
    ) {}
}
