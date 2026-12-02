<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pedido de verificação do perfil: documento e selfie ficam no disco
 * privado só até a agência decidir.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $directory_listing_id
 * @property string|null $document_path
 * @property string|null $selfie_path
 * @property string $status pending | approved | rejected
 * @property string|null $rejection_reason
 * @property Carbon|null $reviewed_at
 * @property Carbon $created_at
 * @property-read DirectoryListing $listing
 */
class ListingVerification extends Model
{
    use BelongsToTenant;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const DISK = 'local';

    protected $fillable = ['directory_listing_id', 'document_path', 'selfie_path', 'status', 'rejection_reason', 'reviewed_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => self::PENDING];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<DirectoryListing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(DirectoryListing::class, 'directory_listing_id')->withoutGlobalScope(TenantScope::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::APPROVED => 'Aprovada',
            self::REJECTED => 'Recusada',
            default => 'Em análise',
        };
    }
}
