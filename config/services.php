<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | Integrações da plataforma. Nenhuma chave tem valor padrão aqui:
    | os valores vêm do .env local ou das variáveis do Coolify.
    | `php artisan platform:check-secrets` impede o container de subir
    | sem elas.
    */

    'evolution' => [
        'url' => env('EVOLUTION_API_URL'),
        'key' => env('EVOLUTION_API_KEY'),
        // Instância da agência: avisa as profissionais e o admin.
        'platform_instance' => env('EVOLUTION_PLATFORM_INSTANCE'),
        // Prefixo do nome da instância de cada profissional (prefixo-t{id}).
        'instance_prefix' => env('EVOLUTION_INSTANCE_PREFIX', 'mbp'),
        // Limite de mensagens por minuto em cada instância.
        'per_minute' => (int) env('EVOLUTION_PER_MINUTE', 20),
    ],

    'jitsi' => [
        'url' => env('JITSI_URL'),
        'app_id' => env('JITSI_APP_ID'),
        'app_secret' => env('JITSI_APP_SECRET'),
    ],

    // Conta Asaas da AGÊNCIA, só para a mensalidade da plataforma.
    // A chave de cada profissional fica criptografada no banco (Fase 2).
    'asaas_platform' => [
        'key' => env('ASAAS_PLATFORM_API_KEY'),
        'environment' => env('ASAAS_PLATFORM_ENV', 'sandbox'),
        'webhook_token' => env('ASAAS_PLATFORM_WEBHOOK_TOKEN'),
    ],

];
