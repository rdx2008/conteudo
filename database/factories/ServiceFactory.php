<?php

namespace Database\Factories;

use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Exige um tenant no contexto (CurrentTenant::run) ou tenant_id explícito.
 *
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    protected $model = Service::class;

    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Relaxante', 'Modeladora', 'Drenagem', 'Pedras Quentes', 'Tântrica', 'Shiatsu']),
            'description' => fake()->sentence(),
            'price_cents' => fake()->numberBetween(12000, 35000),
            'duration_minutes' => fake()->randomElement([60, 90, 120]),
            'is_video' => false,
            'is_active' => true,
        ];
    }
}
