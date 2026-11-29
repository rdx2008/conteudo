<?php

namespace App\Enums;

enum DomainType: string
{
    /** {slug}.PLATFORM_DOMAIN, criado no provisionamento. */
    case Subdomain = 'subdomain';

    /** Domínio próprio da profissional, ativo só depois de verificado. */
    case Custom = 'custom';
}
