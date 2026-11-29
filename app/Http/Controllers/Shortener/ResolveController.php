<?php

namespace App\Http\Controllers\Shortener;

use App\Domains\Links\ShortLinks;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/**
 * Encurtador (escopo P10): {slug} conta o clique em fila e redireciona
 * com 302. Raiz ou slug inexistente vão para a URL de fallback.
 */
final class ResolveController extends Controller
{
    public function __invoke(ShortLinks $links, ?string $slug = null): RedirectResponse
    {
        $link = $slug !== null ? $links->resolve($slug) : null;

        if ($link === null) {
            return redirect()->away($links->fallbackUrl(), 302);
        }

        $links->recordClick($link);

        return redirect()->away($link->target_url, 302);
    }
}
