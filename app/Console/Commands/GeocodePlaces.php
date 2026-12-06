<?php

namespace App\Console\Commands;

use App\Domains\Directory\Geocoder;
use App\Models\City;
use App\Models\Neighborhood;
use Illuminate\Console\Command;

/**
 * Preenche as coordenadas de cidades e bairros que ainda não têm.
 * Respeita o limite do serviço gratuito: uma consulta por segundo.
 */
final class GeocodePlaces extends Command
{
    protected $signature = 'directory:geocode {--retry : tenta de novo os que não foram encontrados}';

    protected $description = 'Busca as coordenadas (centro) de cidades e bairros para o mapa dos anúncios';

    public function handle(Geocoder $geocoder): int
    {
        $retry = (bool) $this->option('retry');

        $cities = City::query()->whereNull('lat')->when(! $retry, fn ($q) => $q->whereNull('geocoded_at'))->get();
        foreach ($cities as $city) {
            $geocoder->city($city);
            $this->line(sprintf('%s: %s', $city->label(), $city->lat !== null ? 'ok' : 'não encontrada'));
            usleep(1_100_000);
        }

        $hoods = Neighborhood::query()->with('city')->whereNull('lat')->when(! $retry, fn ($q) => $q->whereNull('geocoded_at'))->get();
        foreach ($hoods as $hood) {
            $geocoder->neighborhood($hood);
            $this->line(sprintf('%s, %s: %s', $hood->name, $hood->city->label(), $hood->lat !== null ? 'ok' : 'não encontrado'));
            usleep(1_100_000);
        }

        return self::SUCCESS;
    }
}
