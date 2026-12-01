<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos de segurança em todas as respostas web (Fase 9, hardening).
 *
 * Câmera e microfone ficam liberados para a própria origem e para o
 * Jitsi, porque a sala de vídeo roda num iframe do Jitsi.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $headers = $response->headers;
        $headers->remove('X-Powered-By');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        if (! $headers->has('X-Frame-Options')) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        $jitsi = $this->jitsiOrigin();
        $media = $jitsi !== null ? '(self "'.$jitsi.'")' : '(self)';
        $headers->set('Permissions-Policy', implode(', ', [
            'camera='.$media,
            'microphone='.$media,
            'display-capture='.$media,
            'geolocation=()',
            'payment=()',
            'usb=()',
        ]));

        // HSTS só em HTTPS de produção. Sem includeSubDomains: domínios
        // próprios das profissionais podem ter subdomínios fora daqui.
        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }

    private function jitsiOrigin(): ?string
    {
        $url = (string) config('services.jitsi.url');
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
