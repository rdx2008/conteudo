<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $city_id
 * @property string $name
 * @property string $slug
 * @property float|null $lat centro do lugar (nunca endereço de alguém)
 * @property float|null $lng
 * @property Carbon|null $geocoded_at
 * @property-read City $city
 */
class Neighborhood extends Model
{
    protected $fillable = ['city_id', 'name', 'slug'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'geocoded_at' => 'datetime'];
    }

    public static function findOrCreateByName(City $city, string $name): self
    {
        $name = Str::of($name)->squish()->title()->toString();

        return self::query()->firstOrCreate(
            ['city_id' => $city->id, 'slug' => Str::slug($name)],
            ['name' => $name],
        );
    }

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }
}
