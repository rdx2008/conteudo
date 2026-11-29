<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Link curto da rede (escopo P10): {SHORTENER_HOST}/{slug}.
 *
 * Gerenciado pela plataforma, sem BelongsToTenant: o encurtador resolve o
 * slug sem tenant no contexto, e a agência também cria links próprios
 * (tenant nulo). O painel filtra pelo tenant atual.
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property string|null $link_key
 * @property string $slug
 * @property string $target_url
 * @property int $clicks
 * @property bool $is_active
 */
class ShortLink extends Model
{
    protected $fillable = ['tenant_id', 'link_key', 'slug', 'target_url', 'clicks', 'is_active'];

    /** @var array<string, mixed> */
    protected $attributes = ['clicks' => 0, 'is_active' => true];

    protected function casts(): array
    {
        return [
            'clicks' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function url(): string
    {
        $scheme = app()->isProduction() ? 'https' : request()->getScheme();
        $host = (string) config('platform.hosts.shortener');
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);
        $host .= is_int($port) && ! in_array($port, [80, 443], true) ? ':'.$port : '';

        return $scheme.'://'.$host.'/'.$this->slug;
    }
}
