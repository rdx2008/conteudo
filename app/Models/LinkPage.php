<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Página de link na bio da profissional (escopo T13). Uma por tenant.
 *
 * profile: photo, name, bio, instagram. style: accent, shape, background.
 *
 * @property int $id
 * @property int $tenant_id
 * @property array<string, string|null>|null $profile
 * @property array<string, string|null>|null $style
 * @property int $visits
 */
class LinkPage extends Model
{
    use BelongsToTenant;

    public const SHAPES = ['pill' => 'Arredondado', 'soft' => 'Cantos suaves', 'square' => 'Reto'];

    public const BACKGROUNDS = ['noir' => 'Preto e dourado', 'wine' => 'Vinho', 'photo' => 'Foto do site', 'light' => 'Claro'];

    protected $fillable = ['profile', 'style', 'visits'];

    /** @var array<string, mixed> */
    protected $attributes = ['visits' => 0];

    protected function casts(): array
    {
        return [
            'profile' => 'array',
            'style' => 'array',
            'visits' => 'integer',
        ];
    }

    public function profileValue(string $key): ?string
    {
        $value = ($this->profile ?? [])[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function styleValue(string $key, string $default): string
    {
        $value = ($this->style ?? [])[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
