<?php

namespace App\Domains\Messaging\Evolution;

use RuntimeException;

/**
 * Falha na Evolution API. A mensagem nunca contém a chave.
 */
final class EvolutionException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message, $status);
    }

    public function isNotFound(): bool
    {
        return $this->status === 404;
    }
}
