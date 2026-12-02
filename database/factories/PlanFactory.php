<?php

namespace Database\Factories;

use App\Enums\Module;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition(): array
    {
        return [
            'name' => 'Plano '.fake()->unique()->word(),
            'description' => fake()->sentence(),
            'monthly_price_cents' => fake()->numberBetween(4900, 19900),
            // Nos testes o domínio próprio vem incluso; os testes do add-on mudam isto.
            'custom_domain_cents' => 0,
            'default_billing_day' => 5,
            'module_list' => [Module::Scheduling->value, Module::Bio->value],
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    /** @param  list<Module>  $modules */
    public function withModules(array $modules): static
    {
        return $this->state(fn (): array => [
            'module_list' => array_map(fn (Module $m): string => $m->value, $modules),
        ]);
    }

    public function complete(): static
    {
        return $this->withModules(Module::cases());
    }
}
