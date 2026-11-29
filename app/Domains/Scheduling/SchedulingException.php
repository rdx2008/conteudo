<?php

namespace App\Domains\Scheduling;

use DomainException;

/**
 * Regra de negócio da agenda violada. A mensagem é mostrada ao usuário
 * como está, então precisa ser clara e em português.
 */
final class SchedulingException extends DomainException {}
