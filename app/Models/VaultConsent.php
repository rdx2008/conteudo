<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Declaração da profissional a cada envio (decisão D5): titular do
 * conteúdo, maior de idade, autoriza armazenar e entregar aos compradores.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $user_id
 * @property string $terms_version
 * @property string|null $ip
 * @property string|null $user_agent
 * @property int $media_count
 * @property CarbonInterface $accepted_at
 */
class VaultConsent extends Model
{
    use BelongsToTenant;

    public const TERMS_VERSION = '2026-11';

    public const TERMS_TEXT = 'Declaro que sou maior de 18 anos, que sou titular de todos os direitos sobre este conteúdo, que todas as pessoas que aparecem nele são maiores de idade e consentiram, e autorizo a plataforma a armazená-lo e entregá-lo aos compradores que eu liberar.';

    protected $fillable = ['user_id', 'terms_version', 'ip', 'user_agent', 'media_count', 'accepted_at'];

    protected function casts(): array
    {
        return [
            'media_count' => 'integer',
            'accepted_at' => 'datetime',
        ];
    }
}
