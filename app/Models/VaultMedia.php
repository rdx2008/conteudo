<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mídia de um pack. O arquivo fica no disco privado; a entrega é sempre
 * por URL assinada de curta duração (VaultAccess::mediaUrl).
 *
 * @property string $id
 * @property int $tenant_id
 * @property int $vault_item_id
 * @property string $type image, video ou external
 * @property string|null $storage_path
 * @property string|null $watermarked_path
 * @property string|null $external_url
 * @property string|null $mime
 * @property int $size_bytes
 * @property int $position
 * @property int $vault_consent_id
 * @property-read VaultItem $item
 */
class VaultMedia extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'vault_media';

    protected $fillable = ['vault_item_id', 'type', 'storage_path', 'watermarked_path', 'external_url', 'mime', 'size_bytes', 'position', 'vault_consent_id'];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<VaultItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(VaultItem::class, 'vault_item_id');
    }
}
