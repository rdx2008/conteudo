<?php

namespace App\Domains\Video;

/**
 * Jitsi self-hosted com JWT (escopo, seção 9). HS256 com app_id e
 * app_secret do ambiente; o segredo nunca vai para o navegador, só o
 * token curto de cada participante.
 */
final class Jitsi
{
    public function __construct(
        private readonly string $url,
        private readonly string $appId,
        private readonly string $secret,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            rtrim((string) config('services.jitsi.url'), '/'),
            (string) config('services.jitsi.app_id'),
            (string) config('services.jitsi.app_secret'),
        );
    }

    public function configured(): bool
    {
        return $this->url !== '' && $this->appId !== '' && $this->secret !== '';
    }

    /** Host do Jitsi (domínio usado pela IFrame API). */
    public function domain(): string
    {
        return (string) parse_url($this->url, PHP_URL_HOST);
    }

    public function externalApiUrl(): string
    {
        return $this->url.'/external_api.js';
    }

    /**
     * Token de um participante para uma sala.
     *
     * @param  array{id: string, name: string, email?: string|null}  $user
     */
    public function token(string $room, array $user, bool $moderator, int $ttlSeconds): string
    {
        $now = time();

        $payload = [
            'aud' => 'jitsi',
            'iss' => $this->appId,
            'sub' => $this->domain(),
            'room' => $room,
            'iat' => $now,
            'nbf' => $now - 5,
            'exp' => $now + max(60, $ttlSeconds),
            'moderator' => $moderator,
            'context' => [
                'user' => [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'email' => (string) ($user['email'] ?? ''),
                    'moderator' => $moderator ? 'true' : 'false',
                ],
                'features' => [
                    'recording' => false,
                    'livestreaming' => false,
                    'transcription' => false,
                    'outbound-call' => false,
                    'screen-sharing' => true,
                ],
            ],
        ];

        $segments = [
            self::base64url((string) json_encode(['typ' => 'JWT', 'alg' => 'HS256'])),
            self::base64url((string) json_encode($payload)),
        ];
        $segments[] = self::base64url(hash_hmac('sha256', implode('.', $segments), $this->secret, true));

        return implode('.', $segments);
    }

    private static function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
