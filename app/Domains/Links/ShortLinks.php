<?php

namespace App\Domains\Links;

use App\Jobs\RecordShortLinkClick;
use App\Models\ShortLink;
use App\Models\Tenant;
use Illuminate\Support\Str;

/**
 * Encurtador da rede (escopo P10). Um link por (tenant, chave), com slug
 * único na rede inteira. O destino acompanha mudanças (domínio próprio,
 * número de WhatsApp) sem trocar o slug já divulgado.
 */
final class ShortLinks
{
    /** Slugs que não podem ser usados porque viram rotas ou confundem. */
    private const RESERVED = ['admin', 'api', 'painel', 'login', 'entrar', 'www', 'l'];

    /** $slugHint é a parte depois do slug da profissional (ex.: "agendar"). */
    public function forTenant(Tenant $tenant, string $key, string $target, ?string $slugHint = null): ShortLink
    {
        $link = ShortLink::query()->firstOrNew(['tenant_id' => $tenant->id, 'link_key' => $key]);

        if (! $link->exists) {
            $link->slug = $this->uniqueSlug($key === 'page' ? $tenant->slug : $tenant->slug.'-'.Str::slug($slugHint ?? $key));
        }

        if ($link->target_url !== $target) {
            $link->target_url = $target;
        }

        if ($link->isDirty()) {
            $link->save();
        }

        return $link;
    }

    public function resolve(string $slug): ?ShortLink
    {
        return ShortLink::query()->where('slug', Str::lower($slug))->where('is_active', true)->first();
    }

    /** Conta o clique em fila, para o redirect não esperar o banco. */
    public function recordClick(ShortLink $link): void
    {
        RecordShortLinkClick::dispatch($link->id);
    }

    public function resetClicks(Tenant $tenant): void
    {
        ShortLink::query()->where('tenant_id', $tenant->id)->update(['clicks' => 0]);
    }

    public function fallbackUrl(): string
    {
        $configured = config('platform.shortener_fallback');

        return is_string($configured) && $configured !== ''
            ? $configured
            : rtrim((string) config('app.url'), '/').'/';
    }

    private function uniqueSlug(string $base): string
    {
        $base = Str::limit(Str::slug($base), 50, '');
        $base = $base === '' || in_array($base, self::RESERVED, true) ? $base.'-link' : $base;
        $slug = $base;

        for ($i = 2; ShortLink::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
