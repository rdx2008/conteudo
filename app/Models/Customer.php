<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cliente final de uma profissional. Substitui o CPT massage_client.
 * O mesmo e-mail pode ser cliente de várias profissionais: cada uma tem
 * a sua ficha, isolada pelo tenant.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $notes
 * @property bool $is_blocked
 * @property string|null $block_reason
 * @property CarbonInterface|null $birthdate
 * @property CarbonInterface|null $age_verified_at
 * @property string|null $age_terms_version
 */
class Customer extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected $table = 'tenant_customers';

    protected $fillable = [
        'user_id',
        'name',
        'email',
        'phone',
        'document',
        'notes',
        'is_blocked',
        'block_reason',
        'birthdate',
        'age_verified_at',
        'age_terms_version',
    ];

    protected function casts(): array
    {
        return [
            'is_blocked' => 'boolean',
            'birthdate' => 'date',
            'age_verified_at' => 'datetime',
        ];
    }

    /** E-mail sempre minúsculo e sem espaços: é a chave de identificação. */
    public function setEmailAttribute(?string $value): void
    {
        $value = $value === null ? null : mb_strtolower(trim($value));
        $this->attributes['email'] = $value === '' ? null : $value;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** @return HasMany<WalletEntry, $this> */
    public function walletEntries(): HasMany
    {
        return $this->hasMany(WalletEntry::class);
    }

    /** @return HasMany<WalletLot, $this> */
    public function walletLots(): HasMany
    {
        return $this->hasMany(WalletLot::class);
    }
}
