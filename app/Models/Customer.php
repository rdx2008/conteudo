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
 * @property string|null $document
 * @property string|null $asaas_customer_id
 * @property CarbonInterface|null $whatsapp_consent_at
 * @property string|null $whatsapp_consent_source
 * @property CarbonInterface|null $whatsapp_opt_out_at
 * @property CarbonInterface|null $anonymized_at
 * @property CarbonInterface|null $created_at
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
            'whatsapp_consent_at' => 'datetime',
            'whatsapp_opt_out_at' => 'datetime',
            'anonymized_at' => 'datetime',
        ];
    }

    /**
     * Cadastro vindo do site (agendamento ou compra). Quem informa o
     * WhatsApp no formulário aceita os avisos (texto ao lado do campo);
     * o aceite fica registrado com a origem e a data (LGPD).
     */
    public static function fromPublicForm(string $email, string $name, string $phone, string $source): self
    {
        $customer = self::query()->firstOrCreate(
            ['email' => mb_strtolower(trim($email))],
            ['name' => $name, 'phone' => $phone],
        );

        // Só no cadastro novo: o formulário é aberto e quem digita um e-mail
        // que já existe não fala pelo dono dele.
        if ($customer->wasRecentlyCreated && $customer->whatsapp_consent_at === null && $customer->whatsapp_opt_out_at === null) {
            $customer->forceFill(['whatsapp_consent_at' => now(), 'whatsapp_consent_source' => $source])->save();
        }

        return $customer;
    }

    /** Telefone para WhatsApp, ou null se ela recusou as mensagens. */
    public function whatsappPhone(): ?string
    {
        return $this->whatsapp_opt_out_at === null ? $this->phone : null;
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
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
