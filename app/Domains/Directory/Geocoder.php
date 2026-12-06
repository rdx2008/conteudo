<?php

namespace App\Domains\Directory;

use App\Models\City;
use App\Models\Neighborhood;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Coordenadas do CENTRO de cidades e bairros (OpenStreetMap/Nominatim),
 * buscadas uma vez e guardadas. Só nome de lugar público vai na consulta:
 * nada da profissional nem do cliente.
 */
final class Geocoder
{
    private const URL = 'https://nominatim.openstreetmap.org/search';

    private const MAX_KM_FROM_CITY = 40;

    public function city(City $city): void
    {
        $this->fill($city, ['q' => $city->name.', '.$city->state.', Brasil']);
    }

    public function neighborhood(Neighborhood $hood): void
    {
        $city = $hood->city;

        if ($city->lat === null && $city->geocoded_at === null) {
            $this->city($city);
        }

        $this->fill($hood, ['q' => $hood->name.', '.$city->name.', '.$city->state.', Brasil']);

        // Achou um bairro homônimo longe da cidade: descarta (o mapa usa o centro da cidade).
        $city->refresh();
        if ($hood->lat !== null && $city->lat !== null && self::km($hood->lat, $hood->lng, $city->lat, $city->lng) > self::MAX_KM_FROM_CITY) {
            $hood->forceFill(['lat' => null, 'lng' => null])->save();
        }
    }

    /** Distância em km entre dois pontos (fórmula de haversine). */
    public static function km(float $lat1, ?float $lng1, float $lat2, ?float $lng2): float
    {
        $r = deg2rad(...);
        $dLat = $r($lat2 - $lat1);
        $dLng = $r((float) $lng2 - (float) $lng1);
        $a = sin($dLat / 2) ** 2 + cos($r($lat1)) * cos($r($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** @param  array<string, string>  $query */
    private function fill(City|Neighborhood $place, array $query): void
    {
        $point = null;

        try {
            $response = Http::timeout(10)
                ->withHeaders(['User-Agent' => 'directory-geocoder/1.0'])
                ->get(self::URL, [...$query, 'format' => 'jsonv2', 'limit' => 1, 'countrycodes' => 'br']);

            $first = $response->successful() ? ($response->json()[0] ?? null) : null;

            if (is_array($first) && isset($first['lat'], $first['lon'])) {
                $point = [round((float) $first['lat'], 6), round((float) $first['lon'], 6)];
            }
        } catch (Throwable $e) {
            report($e);
        }

        $place->forceFill([
            'lat' => $point[0] ?? $place->lat,
            'lng' => $point[1] ?? $place->lng,
            'geocoded_at' => CarbonImmutable::now(),
        ])->save();
    }
}
