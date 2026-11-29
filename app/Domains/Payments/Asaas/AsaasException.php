<?php

namespace App\Domains\Payments\Asaas;

use RuntimeException;

/**
 * Falha na API do Asaas. A mensagem é segura para mostrar à profissional:
 * nunca contém a chave.
 */
final class AsaasException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message, $status);
    }

    /** Chave inválida, revogada ou sem permissão. */
    public function isAuthError(): bool
    {
        return $this->status === 401 || $this->status === 403;
    }
}
