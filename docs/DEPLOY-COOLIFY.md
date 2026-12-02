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

### Subdomínios das profissionais (`{slug}.PLATFORM_DOMAIN`)

O campo Domains do Coolify não aceita curinga. O roteamento já está no `docker-compose.yml` (labels do serviço `app`, roteador `tenant-sites`). Falta só o certificado curinga, que o Let's Encrypt emite apenas pelo desafio DNS.

**Atenção:** o Coolify não substitui variáveis (`${...}`) dentro de labels. Por isso o domínio está escrito direto nas labels (`conteudo.mastervps.online`). Se o `PLATFORM_DOMAIN` mudar, troque também nas labels. Um segundo ambiente (staging) no mesmo servidor precisa de outro domínio e de outros nomes de roteador, senão os dois entram em conflito no Traefik.

**1. DNS no Cloudflare.** Crie um registro `A` para `*.PLATFORM_DOMAIN` apontando para o IP da VPS, com a nuvem **cinza** (DNS only). A nuvem laranja não serve: o certificado gratuito do Cloudflare não cobre subdomínio de segundo nível, como `ana.conteudo.exemplo.com`.

**2. Token da API do Cloudflare.** Em *My Profile > API Tokens > Create Token*, use o modelo **Edit zone DNS**, restrito à zona do domínio. Copie o token. Ele só é mostrado uma vez.

**3. Resolver no proxy do Coolify.** O roteador usa o resolver chamado `cloudflare`. Se o proxy (*Servers > (servidor) > Proxy > Configuration*) ainda não tiver esse resolver, acrescente ao serviço `traefik`:

```yaml
    environment:
      CF_DNS_API_TOKEN: ${CF_DNS_API_TOKEN:?Defina o token da Cloudflare}
    command:
      # ...mantenha as linhas que já existem e acrescente:
      - "--certificatesresolvers.cloudflare.acme.dnschallenge=true"
      - "--certificatesresolvers.cloudflare.acme.dnschallenge.provider=cloudflare"
      - "--certificatesresolvers.cloudflare.acme.dnschallenge.resolvers=1.1.1.1:53,8.8.8.8:53"
      - "--certificatesresolvers.cloudflare.acme.storage=/traefik/acme-cloudflare.json"
```

O token precisa ter permissão de edição de DNS na zona do domínio. Salve e clique em **Restart Proxy**.

**4. Redeploy** do recurso. Na primeira visita a um subdomínio, o Traefik emite o certificado `*.PLATFORM_DOMAIN`, o que leva de 30 a 90 segundos. Esse certificado vale para todas as profissionais.

O token fica só no proxy da VPS, nunca no repositório. Requisito: Traefik v3, o padrão do Coolify 4. No v2 a sintaxe do `HostRegexp` é outra.

**Domínios próprios das profissionais:** ver seção 6.5.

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

Há duas camadas, e as duas ficam fora da VPS:

1. **Backup do Coolify.** Em **postgres > Backups**, agende backup diário com destino S3 e retenção de 30 dias.
2. **Backup da aplicação (Fase 9).** Ligue `BACKUP_ENABLED=true`, com `BACKUP_DISK=s3` (o mesmo bucket das variáveis `AWS_*`, ou outro disco). O scheduler faz o seguinte:
   - Às 02:30, roda `backup:database`, que faz o `pg_dump` em formato custom, envia para `backups/db/` e apaga os dumps com mais de `BACKUP_RETENTION_DAYS` dias.
   - Às 06:30, roda `backup:verify`, que baixa o último dump e confere com `pg_restore --list` se ele é legível e traz as tabelas principais.
   - Aos domingos, se `BACKUP_VERIFY_DATABASE` estiver preenchida, roda `backup:verify --restore`. Esse comando restaura o dump num banco descartável e conta as profissionais. Antes, crie esse banco vazio no mesmo Postgres: `createdb mbp_restore_test`. Nunca use o nome do banco de produção.

Ligue o **versionamento** no bucket. Guarde a `APP_KEY` num cofre de senhas fora do servidor, porque sem ela as chaves Asaas e WhatsApp das profissionais ficam ilegíveis mesmo com o backup em mãos.

## 6.1 Mensalidade das profissionais (conta Asaas da agência)

A mensalidade é cobrada na conta Asaas **da agência**. As vendas de cada profissional usam a conta dela, configurada no painel dela (Pagamentos).

1. Cadastre no Coolify, como **Secret**:
   - `ASAAS_PLATFORM_API_KEY`: chave de API da conta da agência.
   - `ASAAS_PLATFORM_ENV`: `sandbox` para testar, `production` para valer.
   - `ASAAS_PLATFORM_WEBHOOK_TOKEN`: texto aleatório com 32 caracteres ou mais. Você inventa; ele protege o aviso de pagamento.
2. Faça o deploy e registre o webhook uma vez, pelo terminal do serviço `app`:

   ```
   php artisan platform:asaas-webhook seu-email@exemplo.com
   ```

   O e-mail recebe os avisos do Asaas se o webhook falhar. Rode de novo se trocar a chave ou o token.
3. Opcionais, com estes padrões: `PLATFORM_INVOICE_LEAD_DAYS=5` (fatura gerada N dias antes do vencimento), `PLATFORM_GRACE_DAYS=5` (dias de atraso antes da suspensão), `PLATFORM_ABANDON_DAYS=30` (cadastro sem pagamento é cancelado).

A rotina diária roda às 03:00 (horário de Brasília) no container `scheduler`. Sem a chave da agência, o cadastro funciona e a fatura é criada, mas a página de pagamento mostra "indisponível". Nesse caso, dê baixa manual em **Admin > Faturas > Marcar como paga**.

## 6.2 WhatsApp e e-mails (Fase 4)

Há dois tipos de instância na Evolution:

- **Uma por profissional** (`mbp-t{id}`), criada sozinha na primeira ativação ou quando ela abre **Painel > WhatsApp**. Ela conecta lendo o QR code ali. Os avisos aos clientes dela saem desse número.
- **A da agência**, que avisa as profissionais (novo agendamento, mensalidade, atraso, suspensão, resumo do mês) e o admin.

1. No Coolify:
   - `EVOLUTION_PLATFORM_INSTANCE`: nome da instância da agência. Pode ser uma que já existe na sua Evolution.
   - `PLATFORM_ADMIN_WHATSAPP`: seu número com DDD, só dígitos, para o aviso de mensalidade paga.
   - Opcionais: `EVOLUTION_INSTANCE_PREFIX=mbp` e `EVOLUTION_PER_MINUTE=20` (limite de envios por minuto em cada número).
   - E-mail (reserva quando não há WhatsApp): `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` (Secret, interpolação Literal se tiver `$`) e `MAIL_FROM_ADDRESS`.
2. Redeploy.
3. Em **Admin > Comunicação > WhatsApp da agência**, confira se aparece "Conectado". Se não, clique em **Conectar** e leia o QR code com o celular da agência. Mande uma mensagem de teste.

As mensagens saem pela fila `messages` (Horizon, container `worker`), com nova tentativa e limite por minuto. Se o WhatsApp falhar de vez, a mensagem vai por e-mail. Tudo fica em **Admin > Comunicação > Mensagens**.

Rotinas no `scheduler`: lembretes de agendamento a cada 15 minutos (padrão 24h antes, com link de confirmação de presença) e resumo do mês no dia 1º às 09:00.

## 6.3 Pacotes, VIP e packs (Fase 5)

Não há variável nova. Pontos de atenção:

- **Arquivos dos packs** ficam no volume `storage` (`storage/app/private/vault`), nunca em pasta pública. Esse volume entra no backup: sem ele, as mídias somem.
- **Tamanho do envio:** o serviço `app` aceita até 200 MB por vídeo (`PHP_UPLOAD_MAX_FILE_SIZE`, já no compose). Se o Coolify ou o Cloudflare estiverem na frente com limite menor (o Cloudflare grátis corta em 100 MB), o vídeo maior falha no envio.
- **Venda:** tudo é cobrado pela conta Asaas da própria profissional (Painel › Pagamentos). Sem ela conectada, as vitrines mostram "compra indisponível".
- **Rotina diária** às 08:00 (`monetization:daily`): vence VIPs e avisa 7 dias antes. Créditos de pacote vencem pela rotina da carteira.
- **Cliente final** entra em `/conta` por link mágico (WhatsApp da profissional ou e-mail), sem senha.

## 6.4 Vídeo chamada (Fase 6)

Usa o Jitsi que já existe, com as variáveis `JITSI_URL`, `JITSI_APP_ID` e `JITSI_APP_SECRET` (Secret). O Jitsi precisa estar com autenticação por JWT ligada e com o mesmo app_id e segredo; é a mesma configuração do plugin antigo.

- A sala fica em `https://{profissional}.conteudo.mastervps.online/sala/{sessão}` e abre 5 minutos antes do horário.
- Rotina `video:tick` a cada minuto no `scheduler`: cancela por ausência depois de 5 min, encerra no fim do horário e quando os dois somem por mais de 2 min.
- A tela atualiza o tempo e os minutos cobrados a cada 20 s (sem Reverb por enquanto).

## 6.5 Site, link na bio, encurtador, domínios e diretório (Fase 7)

**Site e link na bio.** A profissional edita em Painel › Meu site e Painel › Link na bio. Fotos e vídeo enviados ficam no volume `storage` (`storage/app/public`), servidos em `/storage/...` pelo `AUTORUN_LARAVEL_STORAGE_LINK`. As imagens e o vídeo padrão do modelo estão em `public/site-assets`.

**Encurtador** (`SHORTENER_HOST`, ex.: `pgl.mastervps.online`). Cada botão da bio vira um link curto (`pgl.mastervps.online/ana-agendar`). Os cliques são contados em fila pelo Horizon. Raiz e slug inexistente vão para `SHORTENER_FALLBACK_URL` ou, se vazio, para o `APP_URL`.

**Diretório** (`DIRECTORY_HOST`, ex.: `meupg.mastervps.online`). Com `DIRECTORY_MODERATION=true` (padrão), anúncio novo aparece em Admin › Presença online › Anúncios para aprovar ou recusar. Suspensão oculta o anúncio; a reativação devolve. Os tipos de massagem do filtro são editados em Admin › Tipos de massagem.

**Domínios próprios.** A profissional cadastra em Painel › Domínio e recebe as instruções de DNS:

1. `TXT _mbp-verify.{domínio}` com o token mostrado na tela (prova que o domínio é dela).
2. `CNAME {domínio} → CUSTOM_DOMAIN_CNAME_TARGET` ou `A {domínio} → CUSTOM_DOMAIN_A_RECORD`.

Variáveis:

| Variável | Exemplo | Para quê |
|---|---|---|
| `CUSTOM_DOMAIN_CNAME_TARGET` | `sites.conteudo.mastervps.online` | Destino do CNAME. Crie esse host como registro A para o IP da VPS. |
| `CUSTOM_DOMAIN_A_RECORD` | IP da VPS | Para domínio raiz (sem www), que não aceita CNAME. |
| `TRAEFIK_DYNAMIC_DIR` | `/traefik-dynamic` | Liga a criação automática de rota + SSL. Vazio: desligado. |
| `TRAEFIK_CERT_RESOLVER` | `letsencrypt` | Resolver HTTP do proxy do Coolify (o padrão dele se chama `letsencrypt`). |

**SSL automático.** O `docker-compose.yml` monta `/data/coolify/proxy/dynamic` (pasta que o Traefik do Coolify já observa) em `/traefik-dynamic` nos serviços `app` e `scheduler`. Com `TRAEFIK_DYNAMIC_DIR=/traefik-dynamic`, cada domínio verificado entra no arquivo `mbp-custom-domains.yaml` dessa pasta, com roteador próprio apontando para o serviço `tenant-sites` e certificado Let's Encrypt. O Traefik lê sem reiniciar. Remover o domínio tira a rota.

Antes de ligar, dê permissão de escrita ao usuário do container (uid 33, `www-data`) uma vez na VPS:

```bash
sudo chgrp 33 /data/coolify/proxy/dynamic && sudo chmod g+w /data/coolify/proxy/dynamic
```

Se o seu Coolify usar outro caminho para a configuração dinâmica (*Servers › Proxy › Dynamic Configurations* mostra a pasta), troque o caminho no compose.

**Rotina diária** às 04:30 (`domains:daily`): tenta verificar quem ainda aguarda DNS, consulta o vencimento pelo RDAP (Registro.br para `.br`) dos domínios com mais de 11 meses e regrava o arquivo do Traefik. Em Admin › Domínios a agência vê pedidos de registro, vencimentos com cor por proximidade e pode mudar a situação manualmente. O registro no Registro.br continua manual.

## 6.6 Lançamento (Fase 9)

**Variáveis novas:**

| Variável | Valor |
|---|---|
| `SESSION_SECURE_COOKIE` | `true` |
| `ADMIN_MFA_REQUIRED` | `true` |
| `OPS_HEALTH_TOKEN` | Marcar como *Secret*. Gerar com `openssl rand -hex 32`. |
| `BACKUP_ENABLED`, `BACKUP_DISK`, `BACKUP_PATH`, `BACKUP_RETENTION_DAYS`, `BACKUP_VERIFY_DATABASE` | Ver a seção 6. |

O redeploy instala o `postgresql16-client` na imagem, que traz o `pg_dump`.

**2FA do admin.** No primeiro login depois do deploy, o painel da agência pede para configurar um app autenticador (Google Authenticator, 1Password, Authy). Faça isso e guarde os códigos de recuperação. Depois apague `SEED_ADMIN_PASSWORD` do Coolify.

**Monitoramento.** No Uptime Kuma, ou em outro monitor HTTP, crie um monitor `GET https://PLATFORM_DOMAIN/ops/saude` com o cabeçalho `Authorization: Bearer <OPS_HEALTH_TOKEN>`.
- Ele responde 503 quando o banco ou o Redis caem, quando o scheduler para de dar sinal por mais de `OPS_SCHEDULER_MAX_LAG` minutos, quando as filas `default` ou `messages` passam de `OPS_QUEUE_MAX` jobs, ou quando o backup tem mais de 30 horas.
- Sem o token, a rota responde 404.

**Cupom de transição.** Em *Admin › Cupons › Cupom de transição*, informe o e-mail da profissional que já era cliente no WordPress e escolha dias grátis ou desconto na 1ª mensalidade.
- O código (`TRANSICAO-XXXXXX`) é de uso único e só vale para aquele e-mail.
- A geração fica registrada na auditoria.

**Dados de demonstração.** Em staging (`APP_ENV` diferente de `production`), rode `php artisan db:seed`. Ele cria as profissionais `ana` e `bia` com serviços, agenda e 60 dias de histórico. Em produção o seeder de demonstração não roda.

**Teste de carga.** O script [`docs/carga/k6-lancamento.js`](carga/k6-lancamento.js) só faz leituras públicas. Ele sobe até 50 visitantes simultâneos por 8 minutos e falha se mais de 1% das requisições der erro ou se o p95 passar de 800 ms.
- Rode de uma máquina fora da VPS, contra o staging ou uma profissional de teste em produção.
- Acompanhe CPU e memória da VPS durante o teste, porque ela também roda Jitsi e Evolution.

```bash
k6 run -e PLATAFORMA=https://plataforma.com.br -e SITE=https://demo.plataforma.com.br -e SERVICO=1 docs/carga/k6-lancamento.js
```

**Checklist final.** No terminal do serviço `app`, rode:

```bash
php artisan backup:database && php artisan backup:verify --restore
php artisan platform:launch-check
```

O `launch-check` confere:
- ambiente, debug, HTTPS, cookie seguro e Redis;
- e-mail, segredos, e o 2FA ligado e configurado;
- se a senha do seed foi removida e se não há contas de demonstração;
- o token do monitor, o backup feito e verificado, e a saúde geral.

Só abra o cadastro para a primeira profissional real quando ele terminar com "Tudo pronto para o lançamento".

## 6.7 Crescimento do diretório (Fase 10)

Não há variável nova: o redeploy cria as tabelas (planos e destaques, estatísticas, verificações) e o scheduler passa a rodar `directory:expire-boosts` de hora em hora.

- **Destaque pago.** Em *Admin › Presença online › Planos de destaque* ficam 3 planos de exemplo (7, 15 e 30 dias). Ajuste nome, duração e preço, ou desative.
  - A profissional contrata em *Anúncio no diretório*. A fatura abre na mesma página de pagamento da mensalidade (Pix ou cartão) e o destaque liga sozinho quando o pagamento é confirmado.
  - A fatura de destaque **não entra** no ciclo da mensalidade: se não for paga, não suspende ninguém.
  - Para dar destaque sem cobrança, use a ação **Dar destaque** em *Admin › Anúncios*.
- **Desempenho.** A tela *Anúncio no diretório › Desempenho* mostra visitas, cliques e agendamentos vindos do diretório. Robôs e prévias de link não contam.
- **Verificação de perfil.** A fila fica em *Admin › Presença online › Verificações*.
  - Documento e selfie ficam no disco privado (`storage/app/private`, volume persistente) e são apagados assim que você aprova ou recusa. Só o super admin os vê, por link assinado de 10 minutos.
  - O selo de verificada continua podendo ser dado ou retirado à mão em *Anúncios*.
- **Google.** Cadastre `https://DIRECTORY_HOST/sitemap.xml` no Google Search Console. As páginas `/cidade-uf/bairro` e `/cidade-uf/tipo/tipo` só entram no mapa quando têm perfil publicado.

## 6.8 Retenção das profissionais (Fase 11)

O redeploy cria as tabelas (campanhas, lista de espera, indicação) e o scheduler passa a rodar `messaging:reactivation` todo dia às 10:30.

**Variáveis (todas opcionais, com valor padrão):**

| Variável | Padrão | O que faz |
|---|---|---|
| `REFERRAL_DISCOUNT_CENTS` | `2500` | Desconto na 1ª mensalidade de quem chega por um link de indicação (centavos). `0` desliga. |
| `REFERRAL_REWARD_CENTS` | `2500` | Crédito que a indicadora ganha quando a indicada paga a 1ª fatura. `0` desliga. |
| `REFERRAL_MAX_REWARDS` | `12` | Indicações premiadas por profissional (anti-abuso). |

- **Campanhas e reativação.** Só vai mensagem para clientes que aceitaram receber avisos por WhatsApp e não pediram para parar, e sempre pelo número da própria profissional.
  - Há limite de 200 clientes por campanha, uma campanha por dia e 20 convites automáticos por dia.
  - A mesma cliente só recebe outra mensagem de marketing depois de 21 dias.
  - Cada mensagem leva um link para a cliente desligar os avisos.
  - A reativação vem **desligada**; a profissional liga em *Campanhas*.
- **Lista de espera.** Aparece no site quando o dia não tem horário. Quando um horário abre (cancelamento, prazo de pagamento vencido, recusa ou remarcação), as 3 primeiras da fila recebem o link.
- **Indicação.** O link fica em *Assinatura › Indique e ganhe*. O crédito é abatido da próxima mensalidade da indicadora, e volta se a fatura for cancelada antes de paga.
- **Números da agência.** O painel do admin ganha receita recorrente, cancelamentos, conversão do cadastro e o gráfico de recebido por mês.

## 6.9 Domínio próprio como produto

O preço é definido **em cada plano**, em *Admin › Planos › Domínio próprio (por mês)*:

| Valor no plano | O que acontece |
|---|---|
| em branco | Domínio próprio não é oferecido nesse plano. |
| `0` | Incluso no plano, sem cobrança extra. |
| `R$ 19,90` (por exemplo) | A profissional pode contratar; o valor é cobrado por mês, somado à mensalidade. |

O redeploy cria os valores iniciais: R$ 19,90 nos planos pagos e incluso no *Completo*. Ajuste em cada plano. Quem já tinha domínio próprio ganha **cortesia** automática, para ninguém ficar sem o site no ar.

**Como funciona:**
- **Contratação.** A profissional contrata em *Domínio*. A primeira cobrança é proporcional, do dia até o próximo vencimento (mês de 30 dias), e abre na mesma página de pagamento da mensalidade (Pix ou cartão). Depois de paga, o domínio é liberado.
- **Cobrança mensal.** O valor entra como o item "Domínio próprio · mensal" na mensalidade. Mudar o preço do plano depois só vale para novas contratações.
- **Cancelamento.** O domínio continua funcionando até o fim do período já pago e sai das próximas mensalidades. A rotina diária (`platform:expire-addons`, às 05:30) encerra o que venceu.
- **Sem direito ao domínio.** O domínio próprio deixa de abrir, sai da configuração do Traefik (sem certificado) e os links voltam ao endereço da plataforma, que continua funcionando.
- **Cortesia.** Em *Admin › Profissionais*, a ação **Dar domínio próprio (cortesia)** libera sem cobrança, até você retirar.
- **Receita.** O domínio vendido entra na receita recorrente do painel do admin.
- **Verificação de disponibilidade.** Em *Domínio*, o botão **Verificar disponibilidade** consulta o RDAP (Registro.br para `.br`, `rdap.org` para os demais) e responde se o domínio parece livre, já está registrado (com o vencimento) ou não foi possível consultar. O resultado fica 10 minutos em cache e o botão tem limite de consultas por minuto. "Livre" é indicação: a agência confirma no registro. O pedido de "registrar para mim" é barrado quando o RDAP mostra que o domínio já tem dono; se o RDAP estiver fora do ar, o pedido segue e a agência confere.

## 7. Problemas comuns

| Sintoma no log | Causa | Solução |
|---|---|---|
| `The "DB_PASSWORD" variable is not set` e `container postgres ... is unhealthy` | `APP_KEY`, `DB_PASSWORD` ou `REDIS_PASSWORD` vazias no Coolify | Preencha as três e faça deploy de novo. Desde esta versão o deploy para logo com `required variable ... is missing` |
| `password authentication failed` depois de trocar `DB_PASSWORD` | O Postgres guarda a senha do primeiro start no volume `pgdata` | Volte a senha antiga, ou apague o volume `pgdata` se o banco ainda estiver vazio |
