<?php

namespace App\Http\Middleware;

use App\Domains\Monetization\CustomerAuth;
use App\Support\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verificação de maior idade (ECA Digital): anúncios e sites das
 * profissionais abrem com as imagens borradas e um popup no centro até a
 * selfie. A foto é analisada no celular (biblioteca Human) e nunca chega
 * ao servidor; aqui fica só o resultado,
 * num cookie criptografado que vale 24 h neste aparelho.
 *
 * Não pede de novo: cliente logado, profissional logada, robôs de busca e
 * de prévia de link, e as páginas que chegam por link direto (pagamento,
 * segurança, entrar na conta, parar mensagens).
 */
final class AgeVerified
{
    public const COOKIE = 'age_ok';

    public const BLOCK_COOKIE = 'age_block';

    public const HOURS = 24;

    public const MIN_AGE = 21;

    public const MAX_ATTEMPTS = 2;

    /** Rotas que abrem por link direto e não mostram conteúdo adulto. */
    private const OPEN_ROUTES = [
        'checkout.*', 'account.access', 'account.access.confirm', 'account.optout', 'account.optout.confirm',
        'tenant.sitemap', 'age.verify',
        'directory.sitemap', 'directory.robots', 'directory.alerts.*', 'directory.age.verify',
    ];

    private const BOTS = '/googlebot|google-inspectiontool|bingbot|duckduckbot|applebot|yandex|baiduspider|slurp|facebookexternalhit|facebot|whatsapp|twitterbot|telegrambot|linkedinbot|discordbot|slackbot/i';

    public function __construct(
        private readonly CurrentTenant $current,
        private readonly CustomerAuth $customers,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $next($request);
        }

        if (self::verified($request) || $request->routeIs(...self::OPEN_ROUTES) || $this->trusted($request)) {
            return $next($request);
        }

        // Veio do portal de anúncios já verificado: vale aqui também.
        $hop = $request->query('av');

        if (is_string($hop) && self::validHop($hop)) {
            $query = $request->query();
            unset($query['av']);
            $url = $request->url().($query !== [] ? '?'.http_build_query($query) : '');

            return redirect($url)->withCookie(self::cookie());
        }

        // A página abre normal, com as imagens borradas e o popup no centro
        // (os layouts públicos incluem age.popup quando $ageGate existe).
        View::share('ageGate', [
            'blocked' => self::blocked($request),
            'retry' => (bool) $request->session()->get('age_retry', false),
            'back' => $request->getRequestUri(),
            'action' => $this->current->get() !== null ? route('age.verify') : route('directory.age.verify'),
        ]);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public static function verified(Request $request): bool
    {
        return (int) $request->cookie(self::COOKIE) > now()->getTimestamp();
    }

    public static function blocked(Request $request): bool
    {
        return (int) $request->cookie(self::BLOCK_COOKIE) > now()->getTimestamp();
    }

    public static function cookie(): SymfonyCookie
    {
        return Cookie::make(self::COOKIE, (string) now()->addHours(self::HOURS)->getTimestamp(), self::HOURS * 60);
    }

    public static function blockCookie(): SymfonyCookie
    {
        return Cookie::make(self::BLOCK_COOKIE, (string) now()->addHours(self::HOURS)->getTimestamp(), self::HOURS * 60);
    }

    /** Token para levar a verificação do portal ao site dela (vale 10 min). */
    public static function hopToken(): string
    {
        return Crypt::encryptString('age:'.now()->addMinutes(10)->getTimestamp());
    }

    private static function validHop(string $token): bool
    {
        try {
            $value = Crypt::decryptString($token);
        } catch (DecryptException) {
            return false;
        }

        return str_starts_with($value, 'age:') && (int) substr($value, 4) > now()->getTimestamp();
    }

    private function trusted(Request $request): bool
    {
        if (preg_match(self::BOTS, (string) $request->userAgent()) === 1) {
            return true;
        }

        // Profissional logada (adulta, com cadastro) ou cliente logado.
        if ($request->user() !== null) {
            return true;
        }

        return $this->current->get() !== null && $this->customers->current() !== null;
    }
}
