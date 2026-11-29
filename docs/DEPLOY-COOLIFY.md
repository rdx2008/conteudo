# Deploy no Coolify

Passo a passo para publicar a plataforma no Coolify da VPS a partir do repositório `rdx2008/conteudo`.

## 1. Criar o recurso

1. No Coolify, abra o projeto e crie um ambiente `production` (branch `main`) e outro `staging` (branch `develop`).
2. Em cada ambiente, adicione um recurso **Public Repository** (ou GitHub App, se o repositório virar privado) apontando para `https://github.com/rdx2008/conteudo`.
3. Escolha o build pack **Docker Compose** e o arquivo `docker-compose.yml`.
4. O Coolify lista os serviços `app`, `worker`, `scheduler`, `postgres` e `redis`. Só o `app` recebe domínio.

## 2. Domínios do serviço `app`

No campo de domínios do serviço `app`, informe todos os hosts fixos com a porta interna `8080`:

```
https://plataforma.com.br:8080,https://admin.plataforma.com.br:8080,https://diretorio.com.br:8080,https://curto.bio:8080
```

**Subdomínios das profissionais** (`{slug}.plataforma.com.br`): use um domínio curinga `https://*.plataforma.com.br:8080`. O certificado curinga exige o desafio DNS do Let's Encrypt configurado no proxy do Coolify (Servers > Proxy). Sem isso, cada subdomínio precisa ser adicionado à mão.

**Domínios próprios das profissionais:** ainda não automatizado. A validação do mecanismo pelo Traefik do Coolify está pendente (ver escopo, seção 3).

## 3. Variáveis de ambiente

Cadastre em **Environment Variables**. Marque como **Secret** as linhas indicadas.

| Variável | Secret | Exemplo / observação |
|---|---|---|
| `APP_KEY` | sim | Gere localmente com `php artisan key:generate --show`. **Guarde uma cópia fora do servidor.** |
| `APP_URL` | | `https://plataforma.com.br` |
| `PLATFORM_DOMAIN` | | `plataforma.com.br` |
| `ADMIN_HOST` | | `admin.plataforma.com.br` |
| `DIRECTORY_HOST` | | `diretorio.com.br` |
| `SHORTENER_HOST` | | `curto.bio` |
| `DB_PASSWORD` | sim | Senha forte, usada pelo Postgres e pela aplicação |
| `REDIS_PASSWORD` | sim | Senha forte |
| `EVOLUTION_API_URL` | | Mesmo valor do `.env` local |
| `EVOLUTION_API_KEY` | sim | Mesmo valor do `.env` local |
| `JITSI_URL` | | Mesmo valor do `.env` local |
| `JITSI_APP_ID` | | Mesmo valor do `.env` local |
| `JITSI_APP_SECRET` | sim | Mesmo valor do `.env` local |
| `SEED_ADMIN_EMAIL` | | E-mail do primeiro super admin |
| `SEED_ADMIN_PASSWORD` | sim | Senha do primeiro super admin |
| `MAIL_*` | `MAIL_PASSWORD` sim | SMTP transacional |

Se alguma variável obrigatória faltar, o container `app` não sobe. O log do deploy mostra quais faltam, sem mostrar valores.

## 4. Primeiro deploy

1. Clique em **Deploy**. O container `app` roda as migrations automaticamente.
2. Crie os planos e o super admin uma única vez, pelo terminal do serviço `app` no Coolify:

   ```
   php artisan db:seed --class=PlatformSeeder --force
   ```

3. Acesse `https://admin.plataforma.com.br` e entre com o e-mail e a senha definidos em `SEED_ADMIN_*`.
4. Depois do primeiro acesso, apague `SEED_ADMIN_PASSWORD` das variáveis.

## 5. Deploy automático

Duas opções:

- **Simples:** ative *Auto Deploy* no Coolify. Todo push publica, mesmo se a CI falhar.
- **Recomendada:** desative o *Auto Deploy*, copie o **Deploy Webhook** de cada ambiente e um **API Token** do Coolify, e cadastre no GitHub em *Settings > Secrets and variables > Actions*:
  - `COOLIFY_TOKEN`
  - `COOLIFY_WEBHOOK_MAIN`
  - `COOLIFY_WEBHOOK_DEVELOP`

  Assim o deploy só acontece depois que testes e varredura de segredos passam.

## 6. Backup

Em **postgres > Backups**, agende backup diário com destino S3 e retenção de 30 dias. O legado não tinha rotina de backup.

## 7. Problemas comuns

| Sintoma no log | Causa | Solução |
|---|---|---|
| `The "DB_PASSWORD" variable is not set` e `container postgres ... is unhealthy` | `APP_KEY`, `DB_PASSWORD` ou `REDIS_PASSWORD` vazias no Coolify | Preencha as três e faça deploy de novo. Desde esta versão o deploy para logo com `required variable ... is missing` |
| `password authentication failed` depois de trocar `DB_PASSWORD` | O Postgres guarda a senha do primeiro start no volume `pgdata` | Volte a senha antiga, ou apague o volume `pgdata` se o banco ainda estiver vazio |
