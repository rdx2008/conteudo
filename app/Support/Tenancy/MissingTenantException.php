<?php

namespace App\Support\Tenancy;

use RuntimeException;

final class MissingTenantException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(
            'Nenhum tenant no contexto atual. Use CurrentTenant::run() em jobs e comandos, '
            .'ou acesse por um host de profissional.'
        );
    }
}
