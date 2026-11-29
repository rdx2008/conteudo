<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Roda no início do container (docker/entrypoint.d). Se faltar alguma
 * variável obrigatória, o container não sobe e o log do Coolify mostra
 * quais faltam. Os valores nunca são exibidos.
 */
final class CheckSecrets extends Command
{
    protected $signature = 'platform:check-secrets';

    protected $description = 'Confere se as variáveis de ambiente obrigatórias existem';

    public function handle(): int
    {
        /** @var list<string> $required */
        $required = config('platform.required_secrets', []);

        $missing = array_values(array_filter(
            $required,
            fn (string $name): bool => trim((string) (getenv($name) ?: ($_ENV[$name] ?? $_SERVER[$name] ?? ''))) === '',
        ));

        if ($missing === []) {
            $this->components->info(count($required).' variáveis obrigatórias presentes.');

            return self::SUCCESS;
        }

        $this->components->error('Variáveis de ambiente obrigatórias ausentes:');

        foreach ($missing as $name) {
            $this->line('  - '.$name);
        }

        $this->line('Cadastre-as em Coolify > Environment Variables e faça o redeploy.');

        return self::FAILURE;
    }
}
