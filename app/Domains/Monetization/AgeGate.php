<?php

namespace App\Domains\Monetization;

use App\Models\Customer;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Verificação de maioridade antes de exibir qualquer pack (seção 12):
 * data de nascimento e aceite dos termos. Fica na sessão do visitante e,
 * se ele estiver logado, na ficha do cliente.
 */
final class AgeGate
{
    public const TERMS_VERSION = '2026-11';

    public const MIN_AGE = 18;

    public function __construct(
        private readonly CurrentTenant $current,
        private readonly CustomerAuth $auth,
    ) {}

    public function passed(): bool
    {
        if (session()->get($this->key()) === true) {
            return true;
        }

        $customer = $this->auth->current();

        return $customer?->age_verified_at !== null && $customer->age_terms_version === self::TERMS_VERSION;
    }

    public static function isAdult(CarbonInterface $birthdate): bool
    {
        return CarbonImmutable::instance($birthdate)->addYears(self::MIN_AGE)->lte(CarbonImmutable::today((string) config('platform.default_timezone')));
    }

    public function confirm(CarbonInterface $birthdate): void
    {
        session()->put($this->key(), true);

        $customer = $this->auth->current();

        if ($customer instanceof Customer) {
            $customer->forceFill([
                'birthdate' => $birthdate,
                'age_verified_at' => CarbonImmutable::now(),
                'age_terms_version' => self::TERMS_VERSION,
            ])->save();
        }
    }

    private function key(): string
    {
        return 'age_ok.'.$this->current->getOrFail()->id;
    }
}
