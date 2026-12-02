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

    // Para onde o encurtador manda a raiz e os slugs que não existem.
    'shortener_fallback' => env('SHORTENER_FALLBACK_URL'),

    // Domínios próprios das profissionais (escopo P8).
    'custom_domains' => [
        // Destino que a profissional aponta no DNS: CNAME para este host
        // ou registro A para este IP. Vazio desliga a conferência daquele tipo.
        'cname_target' => env('CUSTOM_DOMAIN_CNAME_TARGET'),
        'a_record' => env('CUSTOM_DOMAIN_A_RECORD'),
        // Pasta de configuração dinâmica do Traefik (montada do proxy do
        // Coolify). Vazio: a aplicação não grava rotas, o SSL fica manual.
        'traefik_dir' => env('TRAEFIK_DYNAMIC_DIR'),
        'traefik_service' => env('TRAEFIK_TENANT_SERVICE', 'tenant-sites@docker'),
        'traefik_resolver' => env('TRAEFIK_CERT_RESOLVER', 'letsencrypt'),
    ],

    // Diretório: anúncio novo passa pela agência antes de aparecer.
    'directory_moderation' => (bool) env('DIRECTORY_MODERATION', true),

    // 2FA do painel da agência. Desligar só em testes automatizados.
    'admin_mfa_required' => (bool) env('ADMIN_MFA_REQUIRED', true),

    // Monitoramento (escopo, seção 16): /ops/saude no host da plataforma,
    // protegido por token. Vazio: a rota responde 404.
    'ops' => [
        'health_token' => env('OPS_HEALTH_TOKEN'),
        'scheduler_max_lag_minutes' => (int) env('OPS_SCHEDULER_MAX_LAG', 5),
        'queue_max' => (int) env('OPS_QUEUE_MAX', 200),
        'queues' => ['default', 'messages'],
    ],

    // Backup do banco (escopo, seção 16): dump diário fora da VPS.
    'backup' => [
        'enabled' => (bool) env('BACKUP_ENABLED', false),
        // Conexão do banco a copiar. Vazio: a conexão padrão.
        'connection' => env('BACKUP_DB_CONNECTION'),
        'disk' => env('BACKUP_DISK', 's3'),
        'path' => env('BACKUP_PATH', 'backups/db'),
        'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),
        // Banco descartável para o teste de restauração (backup:verify --restore).
        'verify_database' => env('BACKUP_VERIFY_DATABASE'),
    ],

    'default_timezone' => env('TENANT_DEFAULT_TIMEZONE', 'America/Sao_Paulo'),

    // Usado só pelo PlatformSeeder para criar o primeiro super admin.
    'seed_admin' => [
        'email' => env('SEED_ADMIN_EMAIL', 'admin@plataforma.localhost'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

    // Programa de indicação (Fase 11): desconto de boas-vindas na 1ª
    // mensalidade de quem chega pelo link e crédito para quem indicou, dado
    // quando a indicada paga. Valores em centavos; 0 desliga o benefício.
    'referral' => [
        'referred_discount_cents' => (int) env('REFERRAL_DISCOUNT_CENTS', 2500),
        'reward_cents' => (int) env('REFERRAL_REWARD_CENTS', 2500),
        // Indicações premiadas por profissional (anti-abuso).
        'max_rewards' => (int) env('REFERRAL_MAX_REWARDS', 12),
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
