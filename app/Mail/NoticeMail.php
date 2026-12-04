<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * E-mail com o mesmo texto da mensagem de WhatsApp. Negrito do WhatsApp
 * (*texto*) vira Markdown (**texto**) e cada quebra de linha é mantida.
 */
final class NoticeMail extends Mailable
{
    public function __construct(
        public readonly string $subjectLine,
        public readonly string $body,
        public readonly ?string $actionUrl = null,
        /** Nome da profissional quando o e-mail sai em nome dela; nulo é aviso da plataforma. */
        public readonly ?string $brand = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.notice', with: [
            'markdownBody' => self::toMarkdown($this->body, $this->actionUrl),
            'actionUrl' => $this->actionUrl,
            'brand' => $this->brand,
        ]);
    }

    public static function toMarkdown(string $body, ?string $actionUrl = null): string
    {
        // O link já vai no botão: não repete a URL solta no texto.
        if ($actionUrl !== null) {
            $body = str_replace($actionUrl, '', $body);
        }

        $escaped = e(trim($body));
        $bold = (string) preg_replace('/(?<![\w*])\*([^*\n]+)\*(?![\w*])/u', '**$1**', $escaped);
        $lines = array_map('rtrim', explode("\n", $bold));

        return (string) preg_replace("/\n{3,}/", "\n\n", implode("  \n", $lines));
    }
}
