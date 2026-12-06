<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Cidade do diretório. Criada quando a primeira profissional anuncia nela.
 *
 * @property int $id
 * @property string $name
 * @property string $state
 * @property string $slug
 * @property float|null $lat centro do lugar (nunca endereço de alguém)
 * @property float|null $lng
 * @property Carbon|null $geocoded_at
 */
class City extends Model
{
    protected $fillable = ['name', 'state', 'slug'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'geocoded_at' => 'datetime'];
    }

    public static function findOrCreateByName(string $name, string $state): self
    {
        $name = Str::of($name)->squish()->title()->toString();
        $state = Str::upper(Str::substr(trim($state), 0, 2));

        return self::query()->firstOrCreate(
            ['slug' => Str::slug($name.'-'.$state)],
            ['name' => $name, 'state' => $state],
        );
    }

    public function label(): string
    {
        return $this->name.' / '.$this->state;
    }

    /** @return HasMany<Neighborhood, $this> */
    public function neighborhoods(): HasMany
    {
        return $this->hasMany(Neighborhood::class);
    }
}
