# MBP Plataforma

Plataforma SaaS multi-tenant em Laravel para profissionais de massagem: agendamento, créditos, pacotes, planos VIP, conteúdo digital, vídeo chamada, link na bio, diretório e cobrança recorrente das profissionais.

Substitui os plugins WordPress `massage-booking-pro` e `mbp-platform`.

- Escopo completo: [ESCOPO-PLATAFORMA-LARAVEL.md](ESCOPO-PLATAFORMA-LARAVEL.md)
- Deploy: [docs/DEPLOY-COOLIFY.md](docs/DEPLOY-COOLIFY.md)
- Status: **Fase 10 (crescimento do diretório)**: destaque pago, desempenho do anúncio, SEO (bairro, tipo, mapa do site e dados estruturados) e verificação de perfil. Fase 9 (lançamento) concluída no código; falta executar o checklist em produção (docs/DEPLOY-COOLIFY.md, seções 6.6 e 6.7).

## Stack

PHP 8.4, Laravel 13, PostgreSQL 16, Redis + Horizon, Filament (admin da agência), Inertia + Vue 3 (painel da profissional), Blade (sites públicos), Tailwind 4, Pest.

## Rodar localmente

Requisitos: PHP 8.4 com as extensões `intl`, `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `zip`, Composer e Node 22.

```
composer install --ignore-platform-req=ext-pcntl --ignore-platform-req=ext-posix
npm install
cp .env.example .env        # preencha as chaves; no Windows use copy
php artisan key:generate
php artisan migrate --seed
composer dev
```

As flags `--ignore-platform-req` só são necessárias no Windows, porque o Horizon exige extensões que só existem no Linux.

Em desenvolvimento, todo `*.localhost` aponta para a sua máquina:

| Endereço | O que é | Acesso de demonstração |
|---|---|---|
| http://plataforma.localhost:8000 | Site da plataforma | |
| http://admin.plataforma.localhost:8000 | Admin da agência | `admin@plataforma.localhost` |
| http://ana.plataforma.localhost:8000/painel | Painel, plano Completo | `ana@demo.localhost` |
| http://bia.plataforma.localhost:8000/painel | Painel, plano Essencial | `bia@demo.localhost` |

A senha dos acessos de demonstração está em `database/seeders/DemoSeeder.php`. Eles só existem fora de produção.

## Testes

```
vendor/bin/pest
vendor/bin/pint --test
vendor/bin/phpstan analyse
```

## Segredos

Nenhuma chave fica no repositório, que é público. Use `.env` localmente. Em produção, cadastre os valores em **Coolify > Environment Variables** como *Secret*.

Para bloquear commits com segredo na sua máquina, instale o [gitleaks](https://github.com/gitleaks/gitleaks) e ative o hook uma vez:

```
git config core.hooksPath .githooks
```

A CI do GitHub varre todo push com o gitleaks de qualquer forma.

## Organização

| Pasta | Conteúdo |
|---|---|
| `app/Support/Tenancy` | Isolamento por tenant: contexto atual, escopo global, resolução de host |
| `app/Enums/Module.php` | Catálogo único de módulos vendáveis |
| `app/Domains/*/Actions` | Regras de negócio por domínio |
| `app/Domains/Scheduling` | Agenda: horários livres, agendamentos e política, carteira de créditos |
| `app/Domains/Payments` | Asaas da profissional, pedidos, checkout e webhook |
| `app/Domains/Monetization` | Pacotes de crédito, VIP, packs +18 (acesso, envio com autorização, marca d'água), área do cliente e verificação de idade |
| `app/Domains/Video` | Vídeo chamada: minutos, sessões, cobrança em blocos de 15 min e JWT do Jitsi |
| `app/Domains/Messaging` | WhatsApp (Evolution), e-mail, textos das mensagens, lembretes e resumo mensal |
| `app/Filament` | Painel da agência |
| `resources/js/pages` | Painel da profissional (Vue) |
| `routes/{platform,tenant,directory,shortener}.php` | Rotas por host |
