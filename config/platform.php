<?php

/*
|--------------------------------------------------------------------------
| Hosts da plataforma
|--------------------------------------------------------------------------
|
| Uma única aplicação responde a vários hosts. Os hosts fixos abaixo têm
| rotas próprias. Qualquer outro host é tratado como site de uma
| profissional (subdomínio {slug}.PLATFORM_DOMAIN ou domínio próprio
| verificado) e resolvido pela tabela tenant_domains.
|
*/

$domain = env('PLATFORM_DOMAIN', 'plataforma.localhost');

return [

    'domain' => $domain,

    'hosts' => [
        'platform' => env('PLATFORM_HOST', $domain),
        'admin' => env('ADMIN_HOST', 'admin.'.$domain),
        'directory' => env('DIRECTORY_HOST', 'diretorio.localhost'),
        'shortener' => env('SHORTENER_HOST', 'curto.localhost'),
    ],

    // Slugs que nunca podem virar subdomínio de profissional.
    'reserved_slugs' => [
        'www', 'admin', 'api', 'app', 'painel', 'mail', 'smtp', 'ftp',
        'diretorio', 'curto', 'static', 'cdn', 'assets', 'status', 'suporte',
    ],

    'default_timezone' => env('TENANT_DEFAULT_TIMEZONE', 'America/Sao_Paulo'),

    // Usado só pelo PlatformSeeder para criar o primeiro super admin.
    'seed_admin' => [
        'email' => env('SEED_ADMIN_EMAIL', 'admin@plataforma.localhost'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

    // Mensalidade das profissionais (escopo P4), cobrada na conta Asaas da agência.
    'billing' => [
        // A fatura do próximo ciclo é gerada N dias antes do vencimento.
        'lead_days' => (int) env('PLATFORM_INVOICE_LEAD_DAYS', 5),
        // Dias de atraso em que os módulos continuam ligados (inadimplente).
        'grace_days' => (int) env('PLATFORM_GRACE_DAYS', 5),
        // Cadastro sem pagamento é cancelado depois de N dias.
        'abandon_days' => (int) env('PLATFORM_ABANDON_DAYS', 30),
    ],

    // WhatsApp do admin da agência (aviso de mensalidade paga). Só dígitos com DDD.
    'admin_whatsapp' => env('PLATFORM_ADMIN_WHATSAPP'),

    // Variáveis que precisam existir para a aplicação subir em produção.
    // Conferidas por `php artisan platform:check-secrets` no início do container.
    'required_secrets' => [
        'APP_KEY',
        'DB_PASSWORD',
        'EVOLUTION_API_URL',
        'EVOLUTION_API_KEY',
        'JITSI_URL',
        'JITSI_APP_ID',
        'JITSI_APP_SECRET',
    ],

];
