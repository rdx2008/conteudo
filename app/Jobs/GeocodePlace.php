<?php

namespace App\Jobs;

use App\Domains\Directory\Geocoder;
use App\Models\Neighborhood;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Busca as coordenadas do bairro (e da cidade) em segundo plano. */
final class GeocodePlace implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public readonly int $neighborhoodId) {}

    public function handle(Geocoder $geocoder): void
    {
        $hood = Neighborhood::query()->with('city')->find($this->neighborhoodId);

        if ($hood !== null && $hood->lat === null) {
            $geocoder->neighborhood($hood);
        }
    }
}
