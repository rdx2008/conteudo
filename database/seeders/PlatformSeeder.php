<?php

namespace Database\Seeders;

use App\Enums\Module;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Dados mínimos da plataforma: planos e o super admin.
 *
 * Em produção, defina SEED_ADMIN_EMAIL e SEED_ADMIN_PASSWORD no Coolify
 * antes de rodar `php artisan db:seed --class=PlatformSeeder --force`.
 * Sem senha definida, uma senha aleatória é gerada e exibida uma única vez.
 */
class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        Plan::query()->updateOrCreate(['name' => 'Essencial'], [
            'description' => 'Agenda, clientes, serviços e link na bio.',
            'monthly_price_cents' => 4990,
            'custom_domain_cents' => 1990,
            'default_billing_day' => 5,
            'module_list' => [Module::Scheduling->value, Module::Bio->value],
            'sort_order' => 1,
            'is_active' => true,
        ]);

        Plan::query()->updateOrCreate(['name' => 'Profissional'], [
            'description' => 'Tudo do Essencial mais pacotes de crédito e planos VIP.',
            'monthly_price_cents' => 9990,
            'custom_domain_cents' => 1990,
            'default_billing_day' => 5,
            'module_list' => [Module::Scheduling->value, Module::Bio->value, Module::Packages->value, Module::Vip->value],
            'sort_order' => 2,
            'is_active' => true,
        ]);

        Plan::query()->updateOrCreate(['name' => 'Completo'], [
            'description' => 'Todos os módulos da plataforma.',
            'monthly_price_cents' => 19990,
            'custom_domain_cents' => 0,
            'default_billing_day' => 5,
            'module_list' => array_map(fn (Module $m): string => $m->value, Module::cases()),
            'sort_order' => 3,
            'is_active' => true,
        ]);

        $email = (string) config('platform.seed_admin.email');
        $password = (string) config('platform.seed_admin.password');

        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        $generated = $password === '';

        if ($generated) {
            $password = app()->isProduction() ? Str::password(20) : 'password';
        }

        User::query()->create([
            'name' => 'Super Admin',
            'email' => $email,
            'password' => $password,
            'is_super_admin' => true,
            'email_verified_at' => now(),
        ]);

        if ($generated && app()->isProduction() && $this->command !== null) {
            $this->command->warn("Super admin criado: {$email}");
            $this->command->warn("Senha gerada (anote agora, não será exibida de novo): {$password}");
        }
    }
}
