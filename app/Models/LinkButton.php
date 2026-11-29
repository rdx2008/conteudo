<?php

namespace App\Models;

use App\Enums\LinkButtonType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Botão do link na bio. Cada botão aponta para um link curto da rede, que
 * conta os cliques.
 *
 * @property int $id
 * @property int $tenant_id
 * @property LinkButtonType $type
 * @property string $label
 * @property string|null $url
 * @property int $position
 * @property bool $is_active
 * @property int|null $short_link_id
 * @property-read ShortLink|null $shortLink
 */
class LinkButton extends Model
{
    use BelongsToTenant;

    protected $fillable = ['type', 'label', 'url', 'position', 'is_active', 'short_link_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['position' => 0, 'is_active' => true];

    protected function casts(): array
    {
        return [
            'type' => LinkButtonType::class,
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<ShortLink, $this> */
    public function shortLink(): BelongsTo
    {
        return $this->belongsTo(ShortLink::class);
    }
}
