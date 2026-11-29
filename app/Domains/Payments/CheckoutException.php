<?php

namespace App\Domains\Payments;

use DomainException;

/** Falha no checkout com mensagem pronta para o cliente final. */
final class CheckoutException extends DomainException {}
