<?php

namespace App\Models;

use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * "Me avise quando ela estiver disponível" nos anúncios. Só recebe aviso
 * depois de confirmar o próprio WhatsApp (link na primeira mensagem).
 *
 * @property int $id
 * @property int $directory_listing_id
 * @property string $phone 55 + DDD + número
 * @property string $token confirmar e parar avisos
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $last_sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read DirectoryListing $listing
 */
class DirectoryAlert extends Model
{
    protected $fillable = ['directory_listing_id', 'phone', 'token', 'confirmed_at', 'last_sent_at'];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
            'last_sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<DirectoryListing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(DirectoryListing::class, 'directory_listing_id')->withoutGlobalScope(TenantScope::class);
    }
}
