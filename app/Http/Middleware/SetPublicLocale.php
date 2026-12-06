<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idioma das páginas públicas (anúncios e site da profissional): português
 * ou inglês, para turistas e clientes de hotel.
 *
 * Ordem: ?lang=en|pt (e guarda no cookie), cookie, português. Não adivinha
 * pelo idioma do navegador: muito brasileiro usa o celular em inglês, e
 * o botão PT | EN fica sempre à vista. O painel não passa por aqui.
 */
final class SetPublicLocale
{
    public const COOKIE = 'lang';

    /** @var array<string, string> idioma curto => locale do Laravel */
    public const LOCALES = ['pt' => 'pt_BR', 'en' => 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $asked = $request->query('lang');
        $lang = is_string($asked) && isset(self::LOCALES[$asked]) ? $asked : null;

        if ($lang !== null) {
            Cookie::queue(self::COOKIE, $lang, 60 * 24 * 365, null, null, null, true, false, 'Lax');
        } else {
            $stored = $request->cookie(self::COOKIE);
            $lang = is_string($stored) && isset(self::LOCALES[$stored]) ? $stored : 'pt';
        }

        app()->setLocale(self::LOCALES[$lang]);
        Carbon::setLocale(self::LOCALES[$lang]);
        CarbonImmutable::setLocale(self::LOCALES[$lang]);

        $response = $next($request);
        $response->headers->set('Content-Language', $lang === 'en' ? 'en' : 'pt-BR');
        $response->setVary(array_unique([...$response->getVary(), 'Cookie']));

        return $response;
    }

    /** Link desta página no outro idioma (mantém a busca). */
    public static function switchUrl(Request $request, string $lang): string
    {
        return $request->fullUrlWithQuery(['lang' => $lang]);
    }

    public static function current(): string
    {
        return app()->getLocale() === 'en' ? 'en' : 'pt';
    }
}
