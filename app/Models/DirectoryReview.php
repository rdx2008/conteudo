<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Avaliação de um anúncio do diretório. Só quem teve atendimento
 * concluído avalia (uma por agendamento) e a agência modera antes de
 * aparecer no perfil.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $directory_listing_id
 * @property int|null $booking_id
 * @property int|null $customer_id
 * @property string $author_name
 * @property int $rating
 * @property string|null $comment
 * @property string $status pending | approved | rejected
 * @property Carbon|null $moderated_at
 * @property Carbon $created_at
 * @property-read DirectoryListing $listing
 */
class DirectoryReview extends Model
{
    use BelongsToTenant;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** Prazo para avaliar depois do atendimento. */
    public const WINDOW_DAYS = 60;

    protected $fillable = ['directory_listing_id', 'booking_id', 'customer_id', 'author_name', 'rating', 'comment', 'status', 'moderated_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => self::PENDING];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'moderated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<DirectoryListing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(DirectoryListing::class, 'directory_listing_id')->withoutGlobalScope(TenantScope::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::APPROVED => 'Publicada',
            self::REJECTED => 'Recusada',
            default => 'Aguardando',
        };
    }
}
