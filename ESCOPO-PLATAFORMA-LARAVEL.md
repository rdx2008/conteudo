# Escopo — Plataforma MBP em Laravel

> Versão 1.1 do escopo · 29/11/2026
> Origem: plugins WordPress `massage-booking-pro` v2.9.0 (Camada 1) e `mbp-platform` v0.12.0 (Camada 2)
> Status: **decisões fechadas (seção 18), pronto para iniciar a Fase 0**
>
> Mudanças da 1.1: recebimento pela chave Asaas própria de cada profissional, Vault liberado no Asaas, plataforma nova sem importação de dados do WordPress, hospedagem na VPS atual, sem nota fiscal.

---

## 0. Resumo

Hoje o produto é um SaaS montado sobre WordPress Multisite: cada profissional ganha um subsite com o plugin de agendamento, e o site principal cobra a mensalidade via WooCommerce + Asaas. A migração para Laravel junta as duas camadas numa **única aplicação multi-tenant**, sem WordPress, sem WooCommerce e sem um banco por subsite.

O que muda de verdade:

| Hoje (WordPress) | Laravel |
|---|---|
| 1 subsite por profissional (`wpmu_create_blog`) | 1 linha na tabela `tenants`, dados isolados por `tenant_id` |
| WooCommerce como livro de pedidos | Tabelas próprias de `orders`/`charges` + API Asaas direta |
| WP-Cron (depende de pageview) | Laravel Scheduler + filas Redis (Horizon) |
| Options/postmeta soltos | Tabelas tipadas com chaves estrangeiras |
| Temas WP + templates WXR | Site público da profissional com templates próprios |
| Gating via option `mbp_active_modules` | Gating via `tenant->hasModule()` + middleware |
| Segredos hardcoded no plugin | Variáveis de ambiente no Coolify + segredos por tenant criptografados |
| Dados no banco do Multisite | Plataforma começa do zero, sem importação |

---

## 1. Objetivo e princípios

**Objetivo:** recriar 100% das funcionalidades dos dois plugins numa plataforma Laravel, corrigindo as falhas encontradas no legado, e deixar a base pronta para escalar para milhares de profissionais.

**Princípios:**
1. **Paridade funcional primeiro.** Nenhuma feature nova entra antes de todas as atuais funcionarem.
2. **Um código, muitos tenants.** Nada de deploy por profissional.
3. **Dinheiro é dado imutável.** Toda movimentação de crédito, minuto ou cobrança vira lançamento em ledger. Saldo é derivado, nunca editado direto.
4. **Idempotência em tudo que vem de fora.** Webhooks, jobs e cobranças podem chegar duas vezes sem efeito duplicado.
5. **Isolamento por padrão.** Uma query sem escopo de tenant é bug. Isso é garantido por global scope e testado.

---

## 2. Atores e papéis

| Ator | Onde atua | Pode |
|---|---|---|
| **Super admin (agência)** | Painel `admin.` | Tudo: tenants, planos, módulos, cupons, domínios, logs, configs globais |
| **Operador da agência** | Painel `admin.` | Ver tenants, gerar cobrança, reenviar link, sem mexer em planos/configs |
| **Profissional (tenant owner)** | Painel `/painel` do próprio domínio + `/minha-conta` na plataforma | Gerir agenda, clientes, serviços, módulos contratados, sua assinatura |
| **Atendente (opcional, multi-profissional)** | `/painel` do tenant | Agenda e clientes, sem financeiro/configs |
| **Cliente final** | Site público e área do cliente do tenant | Agendar, pagar, comprar pacotes/VIP/packs, entrar em vídeo chamada |
| **Visitante** | Diretório, encurtador, site público | Navegar, clicar em "Agendar" |

Regra herdada do legado: **profissional nunca vê um painel administrativo genérico**. Só o `/painel` dela e a área de assinatura.

---

## 3. Hosts e roteamento

Uma única aplicação responde a vários hosts. O middleware de resolução de tenant decide o contexto pelo host.

| Host | Contexto | Conteúdo |
|---|---|---|
| `plataforma.com.br` | Plataforma | Landing, `/seja-profissional`, `/pagamento/{order}`, `/minha-conta` |
| `admin.plataforma.com.br` | Super admin | Painel Filament |
| `{slug}.plataforma.com.br` | Tenant | Site público, `/painel`, área do cliente, `/l/{slug}`, sala de vídeo |
| `dominio-proprio.com.br` | Tenant (domínio mapeado) | Igual ao subdomínio |
| `diretorio.com.br` | Diretório | Portal de anúncios de todas as profissionais |
| `curto.bio` | Encurtador | `/{slug}` → redireciona e conta clique |

**Domínios próprios e SSL:** o legado deixava DNS e SSL manuais. O deploy é no **Coolify**, cujo proxy padrão é o Traefik. Quando um domínio da profissional é verificado, a aplicação grava um arquivo de configuração dinâmica do Traefik com o roteador daquele host e o resolvedor Let's Encrypt, num volume compartilhado com o proxy. O Traefik lê o arquivo sem reiniciar e emite o certificado. Remover o domínio apaga o arquivo. A profissional só precisa apontar o DNS.

Esse mecanismo precisa ser **validado na Fase 0** no Coolify de vocês. Se o volume do proxy não puder ser montado, a alternativa é trocar o proxy do servidor para Caddy no Coolify e usar On-Demand TLS com um endpoint interno que autoriza só domínios verificados.

**Sessão em domínio próprio:** cookie host-only por domínio (substitui o `cookie-domain-fix.php`). Login cruzado entre a plataforma e o domínio da profissional usa um token de uso único com validade de 60 segundos.

---

## 4. Arquitetura e stack

### 4.1 Stack recomendada

| Camada | Escolha | Motivo |
|---|---|---|
| Linguagem/framework | PHP 8.4 + Laravel 13 | Versão estável atual, com suporte mais longo que a 12 |
| Banco | PostgreSQL 16 | JSONB, constraints fortes, row-level security opcional |
| Cache/filas/locks | Redis + Laravel Horizon | Filas visíveis, retry, rate limit |
| Painel super admin | Filament 4 | CRUD rápido para tenants, planos, cupons, logs |
| Painel da profissional | Inertia.js + Vue 3 + Tailwind | SPA rápida, PWA, mesma experiência do `/painel` atual |
| Site público e área do cliente | Blade + Livewire + Tailwind | SEO, renderização no servidor |
| Arquivos | S3 compatível (privado) | Vault exige arquivos fora da web pública |
| Imagem/vídeo | Intervention Image + FFmpeg em fila | Marca d'água e miniaturas |
| Tempo real | Laravel Reverb | Status online, contador da sala, badge de pendentes |
| Busca | Postgres full-text (Meilisearch depois, se precisar) | Diretório e busca no painel |
| Observabilidade | Sentry + Laravel Pulse + logs estruturados | Erros, filas e lentidão |
| Deploy | Coolify a partir do GitHub | Já instalado na VPS, deploy por push |
| Proxy/SSL | Traefik do Coolify com configuração dinâmica | Domínios próprios automáticos |
| Testes | Pest + Larastan nível 8 + Laravel Dusk (fluxos críticos) | Qualidade |

### 4.2 Organização do código

Monólito modular. Cada domínio tem sua pasta com models, actions, jobs, eventos, policies e rotas.

```
app/
  Domains/
    Platform/       Tenants, Planos, Módulos, Assinatura, Cupons, Provisionamento
    Billing/        Cobrança da plataforma (agência ← profissional)
    Commerce/       Vendas da profissional (profissional ← cliente)
    Scheduling/     Disponibilidade, Serviços, Agendamentos, Política
    Wallet/         Créditos de horas e minutos (ledger)
    Packages/       Pacotes de crédito
    Vip/            Planos VIP
    Vault/          Packs +18
    Streaming/      Vídeo chamada Jitsi
    Links/          Link na bio + encurtador
    Directory/      Anúncios no diretório
    Messaging/      WhatsApp (Evolution), e-mail, templates
    Reports/        KPIs e relatórios
    Privacy/        LGPD, exportação, bloqueio
  Support/          Tenancy, Money, Idempotência, Auditoria
```

Regras de dependência: `Scheduling` não conhece `Vault`. A comunicação entre domínios é por **eventos** (`BookingCreated`, `TenantSuspended`), igual aos hooks do legado, só que tipados.

---

## 5. Multi-tenancy

**Modelo:** banco único, coluna `tenant_id` em toda tabela de dados da profissional.

- Trait `BelongsToTenant` aplica global scope e preenche `tenant_id` automaticamente.
- O tenant atual é resolvido por host no middleware `ResolveTenant` e guardado num singleton `CurrentTenant`.
- Jobs em fila carregam o `tenant_id` e restauram o contexto antes de rodar.
- Teste automatizado varre todos os models e falha se algum model de tenant não usar o trait.
- **Usuários:** tabela `users` global. Um mesmo cliente pode ser cliente de várias profissionais. A relação fica em `tenant_customers` (equivale ao CPT `massage_client` por subsite). Saldo de crédito é sempre **por tenant**, preservando a regra do legado de que crédito nunca vaza entre profissionais.

**Por que não um banco por tenant:** migrations em milhares de bancos, relatórios globais difíceis e custo operacional alto. O isolamento por escopo cobre o requisito. Se um cliente enterprise exigir banco dedicado no futuro, o pacote `stancl/tenancy` permite migrar.

---

## 6. Módulos funcionais

Cada item abaixo tem a origem no legado entre colchetes.

### 6.1 Camada Plataforma (agência)

#### P1. Cadastro público da profissional `[class-signup-page]`
- Página `/seja-profissional` com escolha de plano, dados pessoais, CPF/CNPJ, endereço, WhatsApp, slug desejado e domínio próprio opcional.
- Checagem de disponibilidade de domínio via RDAP `[class-domain-checker]`.
- Aplicação de cupom com prévia do desconto.
- Rate limit por IP e por e-mail.
- Cria `User` (papel profissional), `Tenant` em `pending` e a primeira cobrança.
- Cupom trial ativa o tenant direto, com primeira cobrança em hoje + N dias.

#### P2. Planos `[class-plans]`
- Nome, descrição, valor mensal, dia de cobrança padrão, template de site padrão, módulos incluídos, ordem e ativo.
- Exclusão bloqueada se houver tenants no plano. Só desativação.
- Alterar os módulos de um plano dispara evento que recalcula os módulos de todos os tenants dele.

#### P3. Catálogo de módulos e add-ons `[class-modules]`
- Catálogo fixo em código: `scheduling` e `bio` (base, sempre incluídos), `packages`, `vault`, `vip`, `streaming`, `directory`.
- Preço avulso por módulo configurável pelo super admin.
- Módulos efetivos do tenant = módulos do plano + add-ons contratados.
- Flag `exclude_from_legacy` deixa de existir. Todo tenant nasce com a lista explícita de módulos.
- **Correção do legado:** um único enum `Module` compartilhado por todo o sistema. Acaba a divergência de catálogos entre as camadas.

#### P4. Assinatura e cobrança da plataforma `[class-billing, class-order-bridge, class-cron]`
- Cada ciclo gera um `PlatformInvoice` com valor, vencimento e itens (plano + add-ons, menos desconto).
- Pagamento via **API Asaas direta** (Pix e cartão). O WooCommerce sai.
- Cartão tokenizado no Asaas para cobrança automática nos ciclos seguintes.
- Pix gera QR automaticamente X dias antes do vencimento e envia por WhatsApp.
- Página standalone `/pagamento/{invoice}` com link assinado.
- Webhook Asaas idempotente, validado por token de acesso do webhook.
- Rotina diária, na mesma ordem do legado: marcar vencidas como inadimplentes, suspender quem passou da carência, gerar próximas cobranças, enviar lembretes de 3 e 1 dia, efetivar cancelamentos agendados.
- Cada tenant processado em isolamento: falha de um não trava os outros.
- Limite de tentativas de pagamento por fatura.

#### P5. Cupons `[class-coupons]`
- Tipos: percentual na 1ª cobrança, valor fixo na 1ª cobrança, trial em dias.
- Código único, limite de usos, validade, ativo.
- Reserva de uso atômica para evitar estouro do limite em cadastros simultâneos.

#### P6. Ciclo de vida do tenant `[class-tenants, class-modules-engine]`
Ver máquina de estados na seção 8.1. Efeitos colaterais por evento:

| Evento | Efeito |
|---|---|
| `TenantProvisioned` | Grava módulos do plano, cria dados iniciais |
| `TenantActivated` | Recalcula módulos, republica anúncio se foi ocultado automaticamente |
| `TenantOverdue` | Nada muda nos módulos (carência), avisa por WhatsApp |
| `TenantSuspended` | Remove todos os módulos, site público mostra página "indisponível", anúncio sai do ar |
| `TenantCanceled` | Igual à suspensão, agenda retenção de dados por 90 dias e depois anonimização |
| `TenantAddonsUpdated` | Recalcula módulos e anúncio |

#### P7. Provisionamento `[class-site-provisioner, class-site-templates, class-woo-provisioner]`
- Na 1ª ativação: gera slug único, cria registros iniciais (horário padrão de seg a sex 9h às 18h, sáb desligado), cria página de links, aplica template de site.
- Cria a instância de WhatsApp da profissional na Evolution API.
- Abre um checklist de onboarding no `/painel`: conectar WhatsApp, colar a chave Asaas, cadastrar serviços, publicar o site. Vendas online ficam bloqueadas até a chave Asaas ser validada.
- Não existe mais "ativar tema e plugins": o template é um conjunto de seções configuráveis do site público (ver 6.2.17).
- Falhas viram avisos registrados e notificados ao admin, sem interromper.

#### P8. Domínios `[class-domain-checker, class-domain-mapper]`
- Cadastro de domínio próprio com verificação de DNS (registro TXT ou A/CNAME apontando para a plataforma).
- Status: `none`, `requested`, `awaiting_registration`, `awaiting_dns`, `active`, `expiring`, `expired`.
- Consulta RDAP de vencimento só após 11 meses do registro, e botão "verificar agora".
- Tela de domínios com dias restantes e cores por proximidade.
- Troca de domínio sem reescrever conteúdo: as URLs são geradas em tempo de execução, então o problema de URL absoluta salva no banco deixa de existir.
- O registro do domínio no Registro.br continua manual nesta versão.

#### P9. Diretório da rede `[class-directory-hub, class-directory-sync, class-directory-templates]`
- Portal público com anúncios das profissionais que têm o módulo `directory`.
- Filtros por cidade, bairro e tipo de massagem. Paginação de 12 por página.
- Página de perfil do anúncio com fotos, serviços, preços e botão "Agendar".
- Rota `/ir/agendar/{anuncio}` conta clique e redireciona para o site da profissional com UTM.
- Contagem de visualizações.
- Moderação opcional: anúncio novo entra como pendente.
- Regra do legado preservada: anúncio ocultado automaticamente volta sozinho na reativação. Anúncio despublicado pela profissional não volta sozinho.
- **Correção do legado:** a profissional edita o anúncio no próprio `/painel`. No WordPress essa parte nunca foi implementada.

#### P10. Encurtador `[class-short-links, class-shortener-hub]`
- Tabela global de links curtos com slug único na rede.
- `curto.bio/{slug}` conta clique e redireciona com 302.
- Slug inexistente ou raiz vai para URL configurável.
- Contagem de cliques feita em fila para não atrasar o redirect.

#### P11. Área de assinatura da profissional `[class-tenant-account]`
- `/minha-conta` na plataforma: status, próxima cobrança, histórico de faturas, forma de pagamento preferida.
- Contratar e cancelar add-ons, com cobrança proporcional no próximo ciclo.
- Pedir cancelamento ao fim do período e desfazer o pedido.
- Link para o `/painel` do próprio site.

#### P12. Painel super admin `[class-admin, class-settings]`
- **Profissionais:** lista com filtros por status, KPIs no topo (total, ativas, pendentes, inadimplentes, suspensas, receita mensal), ações em massa, detalhe com histórico.
- Ações: suspender, reativar, gerar cobrança agora, copiar link de pagamento, trocar domínio, marcar domínio registrado, "entrar como" a profissional com registro em auditoria.
- **Planos, Módulos (preços de add-on), Cupons, Domínios.**
- **Configurações:** dias de antecedência da cobrança, dias de carência, notificações, servidor Jitsi, instância Evolution da plataforma, site diretório, domínio curto.
- **Logs** com filtro por nível, contexto e tenant `[class-logs]`.
- **Auditoria:** snapshot antes de operações destrutivas `[class-audit-trail]`.
- **Status do sistema:** filas, scheduler, webhooks recentes, falhas.

#### P13. Notificações da plataforma `[class-notifications]`
- WhatsApp pela instância da agência e e-mail.
- Para a profissional: cobrança gerada, vence em 3 dias, vence em 1 dia, atrasada, suspensa, reativada.
- Para o admin: pagamento confirmado, provisionamento com avisos, domínio perto de vencer.

### 6.2 Camada Profissional (painel `/painel`)

O painel é uma SPA instalável (PWA) com tema claro e escuro, navegação lateral no desktop e barra inferior no celular, igual ao `dashboard/index.php` atual. Itens de módulos não contratados aparecem com cadeado e chamada para contratar.

#### T1. Dashboard `[REST /dashboard/kpis]`
- Agendamentos de hoje, pendentes de aprovação, faturamento do mês, ocupação, próximos atendimentos.
- Busca global por cliente e agendamento.

#### T2. Disponibilidade `[mb_working_hours, mb_availability, mb_blocked_dates]`
- Horário por dia da semana, com intervalo de almoço opcional.
- Bloqueios de dia inteiro ou de faixa de horário.
- Configurações: duração padrão do slot, intervalo entre slots, buffer entre atendimentos, antecedência mínima em dias, máximo de horas por atendimento e por dia, permitir meia hora, tempo de retenção do slot durante o checkout.
- Fuso horário por tenant (o legado assumia o fuso do servidor).

#### T3. Serviços `[massage_service]`
- Nome, descrição, foto, preço, duração, ativo.
- Flag de vídeo chamada com duração de 15 ou 30 minutos.

#### T4. Clientes `[massage_client, class-clients]`
- Ficha com nome, e-mail, telefone, observações, histórico, saldo de créditos e minutos.
- Conta de acesso criada ou vinculada pelo e-mail.
- Ajuste manual de crédito com motivo obrigatório.
- Bloqueio de cliente com motivo `[class-data-tools]`.

#### T5. Agendamentos `[massage_booking, class-ajax-handlers, REST /bookings]`
- Calendário (mês, semana, dia) e lista com filtros.
- Criação pelo painel em assistente e pelo cliente no site público.
- Status: ver máquina de estados na seção 8.2.
- Ações: aprovar, recusar, propor novo horário, remarcar, cancelar com prévia de retenção, marcar como pago, marcar no-show, concluir.
- Proposta de novo horário que o cliente confirma por link.
- Bloqueio de conflito por lock no banco (não pode haver dois agendamentos sobrepostos).
- Multi-profissional opcional `[mbp_multi_provider]`: agendamento vinculado a um atendente.

#### T6. Política de agendamento `[class-booking-policy]`
Todos os valores configuráveis pela profissional:
- Pré-pagamento obrigatório, salvo cobertura por crédito.
- Prazo para pagar (padrão 30 min). Vencido, libera o horário.
- Remarcação permitida e limite por agendamento (padrão 1). O valor pago continua retido.
- Cancelamento com antecedência mínima (padrão 24h) devolve 100% em crédito. Abaixo disso, retém um percentual (padrão 40%).
- No-show retém o mesmo percentual e devolve o resto em crédito.
- Devolução sempre em crédito, nunca em dinheiro. Estorno em dinheiro é ação manual e separada.

#### T7. Carteira de créditos `[class-credit-manager, mbp_package_ledger]`
- 1 crédito = 60 minutos. Saldo guardado em minutos.
- Ledger único por tenant e cliente: `credit`, `reserve`, `release`, `consume`, `refund`, `expire`, `adjust`.
- Lotes com validade, consumo do lote que vence primeiro.
- Saldo disponível = soma dos lançamentos. Nunca há campo de saldo editável.

#### T8. Pacotes de crédito `[class-packages]` · módulo `packages`
- Pacote com nome, quantidade de créditos, preço, validade em dias e serviços aceitos.
- Vitrine pública e compra com pagamento online.
- Agendamento usando crédito do pacote, com reserva no agendamento e consumo na conclusão.
- Expiração automática de pacotes vencidos.

#### T9. Pagamentos dos clientes `[class-woocommerce, class-woocommerce-booking-flow, REST /asaas]`
- Checkout próprio (substitui o WooCommerce e o checkout premium).
- Pix e cartão via Asaas.
- Produtos vendáveis: agendamento avulso, pacote de crédito, plano VIP, pack +18, pacote de minutos.
- Pedido pago dispara o efeito correto: cria o agendamento, concede créditos, ativa o VIP, libera o pack ou concede minutos.
- Pedido cancelado antes da criação do agendamento libera o slot.

**Recebimento pela conta Asaas da própria profissional (decisão D3):**
- A profissional cola o token de API da conta Asaas dela em Pagamentos, no `/painel`. O token é guardado criptografado e só os 4 últimos caracteres aparecem depois de salvo.
- Ao salvar, a plataforma valida o token na API, detecta se é sandbox ou produção, e registra automaticamente o webhook na conta dela apontando para `/webhooks/asaas/tenant/{tenant}` com um token de autenticação exclusivo.
- Ela liga ou desliga Pix e cartão. O checkout só mostra os métodos ligados.
- Cada cliente final é criado como cliente na conta Asaas dela, com o ID guardado em `tenant_customers`.
- O dinheiro cai direto na conta dela. A agência não retém valor nem cobra comissão sobre essas vendas. A receita da agência é só a mensalidade.
- Se o token for revogado ou a API devolver 401, o checkout é bloqueado, a profissional recebe aviso no painel e por WhatsApp, e o super admin vê o alerta na lista de profissionais.
- A conta Asaas da agência é usada **só** para a mensalidade da plataforma (P4). As duas contas nunca se misturam no código: cada chamada recebe explicitamente o contexto de credencial.

#### T10. Planos VIP `[class-vip-plans, class-vip-rest]` · módulo `vip`
- Plano com preço, período em dias, acesso ao Vault, créditos incluídos com validade e serviços aceitos, renovação manual ou automática.
- Assinar um novo plano revoga o anterior e soma os créditos restantes.
- Rotina diária: expira assinaturas vencidas e avisa 7 dias antes.
- Concessão manual pela profissional.

#### T11. Packs +18 (Vault) `[vault/*]` · módulo `vault`
- Pack com título, descrição, prévia, lista de mídias ordenável, preço, nível de acesso (grátis, compra, VIP), marca d'água, fixado.
- Upload de imagem e vídeo para bucket privado, ou mídia externa por URL.
- Entrega por URL assinada de curta duração (30 min, igual ao `TOKEN_TTL`).
- Marca d'água com o nome da profissional aplicada na geração da derivação, nunca no original.
- Perfil público: avatar, banner, nome, @handle, bio, status online (automático por atividade, ou manual), link de agendamento.
- Favoritos, contador de visualizações e estatísticas.
- Concessão manual de acesso.
- Venda como **conteúdo digital** pelo Asaas da profissional, enquadramento já confirmado com o Asaas.
- **Autorização da profissional no envio:** cada upload exige que ela marque a declaração de que é titular do conteúdo e autoriza a plataforma a armazená-lo e entregá-lo aos compradores. A plataforma grava a versão do termo, data, IP e mídia autorizada.
- Verificação de maioridade do comprador antes de exibir qualquer pack. Ver seção 12.

#### T12. Vídeo chamada `[streaming/*]` · módulo `streaming`
- Serviço marcado como vídeo chamada com 15 ou 30 minutos.
- Pacotes de minutos com preço e validade. Carteira de minutos por cliente e tenant, com lotes e consumo do que vence primeiro.
- Agendamento bloqueado se o cliente não tem minutos suficientes, com oferta de pacotes.
- Sessão criada automaticamente no agendamento, com snapshot do preço por minuto.
- Sala em `/sala/{sessao}` com Jitsi IFrame API e JWT curto por participante.
- Heartbeat a cada 20 s, tolerância de 2 min para queda de rede, espera de 5 min no lobby antes de cancelar por ausência.
- Cobrança em blocos de 15 minutos fechados. Minutos reservados não usados voltam para o cliente.
- Contador na tela com tempo e créditos consumidos, atualizado por Reverb.
- Encerramentos possíveis: pela profissional, pelo cliente, por falta de crédito, por ausência de uma das partes.
- Páginas do cliente: agendar, minhas sessões, comprar pacotes.

#### T13. Link na bio `[links/*]` · módulo base `bio`
- Página `/l/{slug}` com foto, nome, bio, cor de destaque, formato de botão e fundo.
- Botões pré-definidos (agendar, WhatsApp, Instagram, packs, VIP, vídeo chamada) que só aparecem se o módulo correspondente estiver ativo.
- Até 2 botões livres.
- Cada botão ganha link curto no encurtador da rede. Contagem de visitas e cliques, com opção de zerar.

#### T14. WhatsApp da profissional `[class-evolution-api, REST /evolution]`
- Cada tenant tem sua instância na Evolution API, criada automaticamente.
- Conexão por QR code no painel, estado da conexão, desconectar, mensagem de teste, log de envios.
- Mensagens para cliente e profissional em: agendamento criado, confirmado, recusado, cancelado, concluído, lembrete, remarcação proposta.
- Templates de mensagem editáveis com variáveis.
- Envio sempre em fila, com retry e limite de envios por minuto.

#### T15. Engajamento `[class-engagement]`
- Lembrete X horas antes (padrão 24h) com link de confirmação `/confirmar/{token}`.
- Relatório mensal no dia 1º por WhatsApp: atendimentos, faturamento, no-shows, cliente mais frequente.

#### T16. Relatórios `[class-reports]`
- Faturamento, ocupação, agendamentos por status, clientes mais frequentes.
- Períodos de 7, 30, 60 dias e personalizado.
- Exportação CSV de clientes e faturamento.

#### T17. Site público da profissional `[site-templates + tema WP]`
O WordPress dava um site inteiro com tema. Aqui o escopo é um **site de uma página com seções**, escolhido a partir de um template:
- Seções: capa, sobre, serviços com preço, pacotes, depoimentos, galeria, localização, contato, agendar.
- Edição no painel: textos, fotos, cores, logo e ordem das seções.
- Páginas fixas geradas pela plataforma: agendar, área do cliente, packs, VIP, vídeo chamada.
- SEO básico: título, descrição, Open Graph, sitemap.
- Página "indisponível" quando o tenant está suspenso.

#### T18. Configurações `[class-settings, REST /settings]`
- Dados do negócio, logo e logo do rodapé, fuso, moeda, formato de data e hora.
- Disponibilidade, política, notificações, WhatsApp, pagamentos.
- Usuários atendentes (se multi-profissional).

### 6.3 Camada Cliente final

#### C1. Área do cliente `[client-dashboard/*, mb_my_reservations, mb_my_packages]`
- Login por e-mail com link mágico ou senha.
- Visão geral: próximos agendamentos, saldo de créditos e minutos, VIP ativo.
- Meus agendamentos: ver, cancelar com prévia da retenção, pedir remarcação, confirmar proposta.
- Comprar pacotes, VIP, packs e minutos.
- Biblioteca de packs comprados e favoritos.
- Minhas sessões de vídeo com botão para entrar na sala.
- Meus dados, exportar e excluir conta (LGPD).

#### C2. Agendamento público `[massage_booking, massage_services, mb_availability]`
- Escolher serviço, data e horário disponível.
- Identificar-se ou criar conta.
- Pagar ou usar crédito.
- Consulta de agendamento por e-mail e telefone para quem não tem conta.

---

## 7. Modelo de dados

Convenções: `id` bigint, `created_at`/`updated_at`, dinheiro em **centavos inteiros**, datas em UTC. Tabelas marcadas com 🔒 têm `tenant_id` e global scope.

### 7.1 Plataforma (globais)

```
users                id, name, email, phone, password?, email_verified_at, birthdate?, age_verified_at?
tenants              id, owner_user_id, name, legal_name, document, phone, whatsapp,
                     address_*, slug, status, plan_id, billing_day, preferred_billing_type,
                     coupon_id?, asaas_customer_id, asaas_card_token (encrypted),
                     next_charge_date, cancel_at_period_end, canceled_at,
                     suspended_at, timezone, settings (jsonb)
tenant_domains       id, tenant_id, host, is_primary, status, verification_token,
                     verified_at, registered_at, expires_at, reminder_sent_at
plans                id, name, description, monthly_price_cents, default_billing_day,
                     site_template_key, sort_order, is_active
                     module_list (json, slugs do enum Module; base sempre incluídos)
module_prices        module, price_cents
tenant_addons        id, tenant_id, module, price_cents, started_at, ended_at
tenant_modules       tenant_id, module             (cache materializado dos módulos efetivos)
coupons              id, code, type, value, trial_days, max_uses, used_count, valid_until, is_active
coupon_redemptions   id, coupon_id, tenant_id, invoice_id
platform_invoices    id, tenant_id, number, period_start, period_end, due_date,
                     subtotal_cents, discount_cents, total_cents, status, paid_at, attempts
platform_invoice_items id, invoice_id, description, module?, amount_cents
payments             id, payable_type, payable_id, gateway, gateway_charge_id, method,
                     amount_cents, status, pix_qr, pix_copy_paste, invoice_url, paid_at, raw (jsonb)
webhook_events       id, provider, external_id (unique), payload, processed_at, error
directory_listings   id, tenant_id, title, slug, city_id, neighborhood_id, description,
                     cover_path, status, auto_hidden, views, booking_clicks, published_at
directory_listing_types listing_id, massage_type_id
cities, neighborhoods, massage_types
short_links          id, tenant_id, link_key, slug (unique global), target_url, clicks, is_active
platform_settings    key, value (jsonb)
audit_logs           id, actor_id, tenant_id?, entity_type, entity_id, action, before, after, ip
system_logs          id, level, context, tenant_id?, message, extra
```

### 7.2 Profissional 🔒

```
tenant_customers     id, tenant_id, user_id, name, email, phone, document?, notes,
                     is_blocked, block_reason, asaas_customer_id
tenant_payment_settings tenant_id, asaas_api_key (encrypted), asaas_key_hint, environment,
                     webhook_id, webhook_token (encrypted), pix_enabled, card_enabled,
                     validated_at, last_error_at, last_error
staff_members        id, tenant_id, user_id?, name, photo_path, is_active        (multi-profissional)
working_hours        id, tenant_id, staff_id?, weekday, start_time, end_time, is_active
time_blocks          id, tenant_id, staff_id?, date, start_time?, end_time?, reason
services             id, tenant_id, name, description, photo_path, price_cents,
                     duration_minutes, is_video, video_duration, is_active
bookings             id, tenant_id, customer_id, service_id, staff_id?, starts_at, ends_at,
                     status, payment_status, price_cents, paid_cents, credit_minutes_used,
                     reschedule_count, payment_due_at, confirm_token, confirmed_by_client_at,
                     proposed_starts_at?, cancel_reason, source
booking_status_history id, booking_id, from, to, actor_id?, note
wallet_lots          id, tenant_id, customer_id, kind (hours|video), minutes, source_type,
                     source_id, expires_at
wallet_entries       id, tenant_id, customer_id, lot_id?, kind, type, minutes, booking_id?,
                     session_id?, note, actor_id?
packages             id, tenant_id, name, credits, price_cents, validity_days, is_active
package_services     package_id, service_id
customer_packages    id, tenant_id, customer_id, package_id, order_id, expires_at, status
vip_plans            id, tenant_id, name, price_cents, period_days, vault_access,
                     credits, credit_validity_days, renewal_type, is_active
vip_plan_services    vip_plan_id, service_id
vip_subscriptions    id, tenant_id, customer_id, vip_plan_id, status, started_at, expires_at,
                     credits_granted, order_id?, renewed_from_id?
vault_profiles       tenant_id, display_name, handle, bio, avatar_path, banner_path,
                     status_mode, booking_url, watermark_name, last_active_at
vault_items          id, tenant_id, title, description, preview_media_id, access_tier,
                     price_cents, watermark, is_pinned, views, favorites_count, status
vault_media          id (uuid), tenant_id, item_id, type, storage_path, external_url,
                     watermarked_path, thumb_path, position, duration_seconds, consent_id
vault_consents       id, tenant_id, user_id, terms_version, ip, user_agent, accepted_at
vault_grants         id, tenant_id, customer_id, item_id?, tier, order_id?, expires_at
vault_favorites      customer_id, item_id
video_packs          id, tenant_id, name, minutes, price_cents, validity_days, is_active
video_sessions       id, tenant_id, booking_id, staff_user_id, customer_id, room_name,
                     scheduled_start, scheduled_duration, status, pro_joined_at,
                     client_joined_at, started_at, ended_at, last_hb_pro, last_hb_client,
                     minutes_reserved, minutes_consumed, minutes_refunded,
                     price_per_minute_cents
orders               id, tenant_id, customer_id, number, status, total_cents, paid_at,
                     expires_at, idempotency_key
order_items          id, order_id, purchasable_type, purchasable_id, description,
                     quantity, amount_cents, meta (jsonb)
link_pages           tenant_id, slug, profile (jsonb), style (jsonb), visits
link_buttons         id, tenant_id, type, label, url?, position, is_active, short_link_id
site_pages           tenant_id, template_key, sections (jsonb), seo (jsonb), published_at
whatsapp_instances   tenant_id, instance_name, api_key (encrypted), state, connected_at
message_templates    id, tenant_id, event, channel, body, is_active
message_logs         id, tenant_id, channel, to, event, status, error, sent_at
tenant_settings      tenant_id, key, value (jsonb)
```

`payments` e `webhook_events` servem às duas camadas pelo relacionamento polimórfico `payable` (`platform_invoices` ou `orders`).

---

## 8. Máquinas de estado

Implementadas com enums e uma classe de transição que valida o caminho e grava histórico.

### 8.1 Tenant

```
pending ──pagou/trial──▶ active ──fatura vencida──▶ overdue ──carência──▶ suspended
   │                       ▲  │                        │                     │
   │                       │  └──pediu cancelamento    └──pagou──▶ active    └──pagou──▶ active
   │                       │       (fim do período)
   └──abandonou 30d──▶ canceled ◀───────────────────────────────────────────── cancelou
```

### 8.2 Agendamento

```
pending_payment ──pago/crédito──▶ pending ──aprovou──▶ confirmed ──atendeu──▶ completed
      │                             │  │                  │  │
      └─prazo venceu─▶ expired      │  └─recusou─▶ rejected │  └─faltou─▶ no_show
                                    │                     │
                                    └─propôs horário─▶ rescheduling_pending ──cliente aceitou──▶ confirmed
                                                          │
                     qualquer estado ativo ──cancelou──▶ cancelled
```

Cada transição de saída (`expired`, `rejected`, `cancelled`, `no_show`) aplica a política e gera lançamentos na carteira.

### 8.3 Sessão de vídeo

```
scheduled ──ambos entraram──▶ started ──▶ ended_by_pro | ended_by_client | ended_no_credit
    │
    ├─profissional não veio em 5 min──▶ cancelled_no_pro      (devolve tudo ao cliente)
    └─cliente não veio em 5 min───────▶ cancelled_no_client   (aplica política)
```

### 8.4 Fatura e pedido

```
draft ──▶ open ──▶ paid
            │ └──▶ overdue ──▶ paid
            └──▶ canceled | failed
```

---

## 9. Integrações externas

| Serviço | Uso | Observações |
|---|---|---|
| **Asaas (agência)** | Mensalidade da plataforma | Chave e ambiente no `.env`. Webhook em `/webhooks/asaas/platform` |
| **Asaas (profissional)** | Vendas aos clientes finais | Chave de cada profissional, criptografada no banco. Webhook registrado automaticamente em `/webhooks/asaas/tenant/{tenant}` |
| **Evolution API** | WhatsApp da agência e de cada profissional | Criar instância, QR code, estado, enviar texto. Chave global só no `.env` |
| **Jitsi (self-hosted)** | Vídeo chamada | JWT HS256 com `app_id`/`app_secret` do `.env`. Sala por sessão |
| **RDAP (rdap.org)** | Disponibilidade e vencimento de domínio | Timeout 8 s, cache 1 h |
| **S3 compatível** | Mídias do Vault, fotos, logos | Bucket privado, URLs assinadas |
| **E-mail (SMTP/SES)** | Transacional | Templates Markdown do Laravel |
| **Caddy** | SSL automático em domínios próprios | Endpoint `ask` interno |

Toda integração fica atrás de uma interface (`PaymentGateway`, `WhatsAppProvider`, `VideoProvider`) com implementação fake para testes.

---

## 10. Rotinas agendadas e filas

| Rotina | Frequência | Origem no legado |
|---|---|---|
| Ciclo de cobrança da plataforma (5 etapas em ordem) | Diária 03:00 | `mbpp_daily_billing_cycle` |
| Expirar agendamentos sem pagamento | A cada 5 min | `mbp_policy_expire_unpaid` |
| Liberar pendentes sem aprovação após X horas | De hora em hora | `mbp_cron_release_pending` |
| Lembretes de agendamento com link de confirmação | A cada 15 min | `mb_send_reminders` |
| Expirar lotes de crédito e pacotes | 2x ao dia | `mbp_check_package_expiration` |
| Expirar VIP e avisar 7 dias antes | Diária | `mbp_vip_daily_cron` |
| Monitorar sessões de vídeo (lobby, heartbeat) | A cada minuto | `MBP_Streaming_Cron` |
| Relatório mensal da profissional | Dia 1º 09:00 | `mbp_monthly_report` |
| Checar vencimento de domínios | Diária | cron de domínios |
| Anonimizar tenants cancelados há 90 dias | Diária | novo |
| Limpar arquivos órfãos do Vault | Semanal | novo |

Filas separadas: `billing` (prioridade alta), `webhooks`, `notifications`, `media`, `default`. Um único cron do servidor chama `php artisan schedule:run` a cada minuto. Isso resolve o alerta do legado sobre WP-Cron depender de visitas.

---

## 11. Rotas e API

### 11.1 Rotas web principais

```
Plataforma
  GET  /                         landing
  GET  /seja-profissional        cadastro
  GET  /pagamento/{invoice}      pagamento da mensalidade (URL assinada)
  GET  /minha-conta              área de assinatura
  POST /webhooks/asaas/platform          webhook da conta da agência
  POST /webhooks/asaas/tenant/{tenant}   webhook da conta de cada profissional
                                         (ambos sem sessão, validados por token)

Tenant
  GET  /                         site público
  GET  /agendar                  agendamento
  GET  /l/{slug}                 link na bio
  GET  /confirmar/{token}        confirmação 24h
  GET  /packs, /packs/{item}     vault
  GET  /vip                      planos VIP
  GET  /video/agendar | /video/sessoes | /video/pacotes
  GET  /sala/{session}           sala Jitsi
  GET  /checkout/{order}         checkout
  GET  /conta/...                área do cliente
  GET  /painel/{any?}            SPA da profissional

Diretório
  GET  /, /anuncio/{slug}, /ir/agendar/{listing}

Encurtador
  GET  /{slug}
```

### 11.2 API do painel

JSON sob `/painel/api/v1`, autenticação por sessão com Sanctum. Mapeia os mais de 90 endpoints REST do plugin atual, agrupados em: `dashboard`, `calendar`, `bookings`, `customers`, `services`, `availability`, `settings`, `policy`, `packages`, `vip`, `vault`, `video`, `links`, `whatsapp`, `payments`, `reports`, `search`, `modules`, `exports`.

Cada grupo de módulo passa pelo middleware `module:{slug}`, que devolve 403 com `module_inactive` igual ao `MBP_Modules::guard()` atual.

### 11.3 Eventos de domínio

`TenantRegistered`, `TenantProvisioned`, `TenantActivated`, `TenantOverdue`, `TenantSuspended`, `TenantCanceled`, `TenantAddonsUpdated`, `PlanModulesUpdated`, `TenantDomainChanged`, `InvoicePaid`, `OrderPaid`, `OrderCanceled`, `BookingCreated`, `BookingConfirmed`, `BookingRejected`, `BookingCancelled`, `BookingCompleted`, `BookingNoShow`, `BookingRescheduled`, `BookingReminderDue`, `VideoSessionEnded`, `VipExpiring`.

---

## 12. Segurança, privacidade e conformidade

**Segredos**
- Chaves da Evolution, segredo do Jitsi e chave Asaas só em variáveis de ambiente, nunca no código nem no repositório.
- As chaves atuais da Evolution e do Jitsi **são mantidas**. Elas ficam no `.env` local, ignorado pelo git, e em **Coolify > Environment Variables** marcadas como *Secret*.
- `config/services.php` lê `env('EVOLUTION_API_KEY')` e `env('JITSI_APP_SECRET')` **sem valor padrão**. Se a variável faltar, a aplicação falha ao subir com mensagem clara, em vez de usar uma chave embutida.
- O repositório `rdx2008/conteudo` é **público**. Um teste de CI e um hook de pre-commit (gitleaks) bloqueiam qualquer commit que contenha chave, token ou segredo.
- As chaves continuam presentes no zip do plugin legado. Esse zip não deve ser compartilhado nem versionado.
- Segredos por tenant (chave Asaas da profissional, token do webhook dela, token de cartão, chave da instância WhatsApp) com cast `encrypted`. A `APP_KEY` tem backup fora do servidor, porque sem ela essas chaves ficam ilegíveis.

**Acesso**
- Policies por recurso. Profissional só vê o próprio tenant. Atendente sem acesso a financeiro.
- "Entrar como" do admin gravado em auditoria e com banner visível na sessão.
- 2FA obrigatório para super admin, opcional para profissional.
- Rate limit em login, cadastro, pagamento, webhooks e encurtador.

**Conteúdo +18**
- O conteúdo é digital e entregue sob autorização da profissional, registrada a cada envio (`vault_consents`).
- Verificação de idade do comprador antes de exibir qualquer pack, com data de nascimento e aceite de termos registrado.
- Termos de uso específicos para a profissional que publica conteúdo, com declaração de que é maior de idade e titular das imagens.
- A profissional pode retirar a autorização de uma mídia a qualquer momento. A mídia sai do ar e as URLs assinadas param de ser emitidas.
- Canal de denúncia e remoção rápida pelo super admin.
- Prévias públicas sem nudez explícita, controladas por flag de moderação.

**LGPD**
- Exportação e exclusão de dados do cliente pelo próprio cliente e pela profissional.
- Exclusão vira anonimização quando existe registro financeiro que precisa ser mantido.
- Registro de consentimento para comunicação por WhatsApp.
- Retenção definida: dados de tenant cancelado anonimizados após 90 dias, notas fiscais e pagamentos mantidos pelo prazo legal.

**Arquivos**
- Upload validado por tipo real e tamanho. Mídias do Vault nunca ficam em URL pública permanente.

---

## 13. Correções em relação ao legado

| Problema no WordPress | Solução no Laravel |
|---|---|
| API key Evolution e segredo Jitsi no código | `.env` e rotação imediata |
| Hook `wp_initialize_site` prometido no README não existe na v2.9.0 | Não existe mais subsite: o provisionamento é uma action testada |
| Módulo `directory` vendido sem quem escreva o anúncio | Editor de anúncio no painel |
| Catálogos de módulos diferentes nas duas camadas | Enum único `Module` |
| Asaas centralizado no provisionador e token próprio no painel da profissional | Agência só para mensalidade, profissional com chave própria para vendas, sem mistura |
| WP-Cron dependente de visitas | Scheduler com cron real |
| Saldo de crédito em user_meta editável | Ledger imutável |
| URLs absolutas salvas no banco quebram na troca de domínio | URLs geradas em tempo de execução |
| Fuso do servidor | Fuso por tenant |
| Status de pagamento em vários metas soltos | Tabelas `orders`/`payments` com estados validados |
| Retrocompatibilidade "sem option = libera tudo" | Módulos sempre explícitos |

---

## 14. Lançamento sem migração (decisão D7)

A plataforma Laravel começa do zero. Nenhum dado do WordPress é importado.

- **Sem importador.** Não há leitura do banco do Multisite, conversão de senhas phpass nem cópia de uploads.
- **Profissionais atuais** fazem um cadastro novo. Um cupom de transição (trial ou desconto) pode ser gerado pelo super admin para quem já é cliente.
- **Clientes finais, saldos de crédito, VIPs ativos e packs comprados** não são transferidos. A agência precisa combinar com cada profissional como honrar saldos em aberto no sistema antigo antes de desligá-lo.
- **Seeders de demonstração** criam planos, módulos, um tenant de exemplo com serviços e agenda, para staging e para a profissional ver o painel pronto.
- **Virada:** o WordPress continua no ar até a última profissional migrar por conta própria. Depois disso ele é desligado e o backup final é arquivado.

---

## 15. Qualidade e testes

- Pest para unidade e feature. Meta de cobertura: 90% em `Billing`, `Wallet`, `Scheduling/Policy` e `Streaming`. 70% no geral.
- Testes de isolamento de tenant em todos os endpoints.
- Testes de concorrência: dois clientes no mesmo horário, webhook duplicado, cupom no limite.
- Fakes para Asaas, Evolution e Jitsi. Testes de contrato contra o sandbox Asaas em pipeline separado.
- Dusk para os fluxos críticos: cadastro e pagamento da profissional, agendamento com pagamento, compra de pacote, entrada na sala.
- Larastan nível 8, Pint, CI no GitHub Actions bloqueando merge com falha.

---

## 16. Infraestrutura e deploy

- **Repositório:** `github.com/rdx2008/conteudo`, público. Branch `main` vai para produção, `develop` vai para staging.
- **Ambientes:** local (Laravel Sail), staging com Asaas sandbox e produção, os dois como projetos separados no **Coolify** da VPS atual.
- **Recursos no Coolify, por ambiente:**
  - **app**: imagem Docker do projeto (Dockerfile próprio com PHP 8.4-FPM, Nginx e extensões), domínios da plataforma, healthcheck em `/up`.
  - **worker**: mesma imagem rodando `php artisan horizon`.
  - **scheduler**: mesma imagem rodando `php artisan schedule:work`.
  - **PostgreSQL 16** e **Redis** como serviços gerenciados pelo Coolify, com backup agendado do próprio Coolify para destino S3.
- **Variáveis de ambiente:** todas as chaves do `.env.example` cadastradas no Coolify. As marcadas como segredo ficam como *Secret*, inclusive Evolution e Jitsi.
- **Deploy:** webhook do GitHub dispara o build no Coolify depois que a CI do GitHub Actions passa. Migrations rodam no comando de pós-deploy. Rollback pela lista de deploys do Coolify.
- **Arquivos:** bucket S3 compatível externo para o Vault, porque mídia de vídeo enche disco de VPS rápido. MinIO como serviço do Coolify é aceitável só no início.
- Jitsi e Evolution continuam onde já estão.
- **Backup:** dump diário do Postgres enviado para fora da VPS, retenção de 30 dias, e versionamento no bucket. O legado não tinha rotina de backup.
- **Capacidade:** antes da Fase 6 é preciso medir CPU e memória da VPS, porque ela já roda Jitsi e Evolution. Se faltar folga, a aplicação vai para outra VPS no mesmo provedor.
- **Monitoramento:** Sentry, Pulse, alerta se o scheduler parar ou se a fila `billing` acumular.

---

## 17. Roadmap em fases

Cada fase termina com algo usável em staging.

| Fase | Entrega | Pronto quando |
|---|---|---|
| **0. Fundação** | Projeto, Dockerfile, deploy no Coolify, CI com gitleaks, tenancy, auth, hosts, validação do SSL para domínio próprio, Filament, layout do painel, enum de módulos | Push na `develop` publica o staging no Coolify, e dois tenants de teste acessam seus painéis sem ver dados um do outro |
| **1. Agenda** | Disponibilidade, serviços, clientes, agendamentos, calendário, política, carteira de créditos | Cliente agenda pelo site, profissional aprova, cancelamento devolve crédito certo |
| **2. Pagamentos dos clientes** | Tela da chave Asaas da profissional, validação, registro automático do webhook, pedidos, checkout Pix e cartão, pagamento de agendamento | Profissional cola a chave sandbox dela e um agendamento pré-pago cai na conta dela de ponta a ponta |
| **3. Plataforma SaaS** | Cadastro, planos, cupons, cobrança recorrente, ciclo de vida, área de assinatura, admin de tenants | Profissional se cadastra, paga, recebe o painel, é suspensa ao atrasar e volta ao pagar |
| **4. Comunicação** | WhatsApp por tenant e da agência, e-mails, lembretes, confirmação 24h, relatório mensal | Todas as mensagens do legado disparam pelos eventos novos |
| **5. Monetização** | Pacotes, VIP, Vault com autorização por envio e verificação de idade | Compra de cada produto libera o efeito correto |
| **6. Vídeo chamada** | Pacotes de minutos, sessões, sala Jitsi, cobrança em blocos | Sessão de 30 min cobra e devolve minutos corretamente nos 6 encerramentos possíveis |
| **7. Presença online** | Site público com templates, link na bio, encurtador, domínios próprios com SSL, diretório | Profissional publica site no domínio dela e aparece no diretório |
| **8. Relatórios e LGPD** | KPIs, relatórios, CSV, exportação e exclusão de dados, auditoria | Paridade com os relatórios do legado |
| **9. Lançamento** | Seeders de demonstração, cupom de transição, hardening, teste de carga na VPS, backup validado | Primeira profissional real cadastrada, pagando e vendendo em produção |

Fases 4, 5 e 7 dependem só da Fase 1 e podem andar em paralelo depois dela.

---

## 18. Decisões tomadas

Fechadas em 29/11/2026.

| # | Decisão | Escolha | Consequência no escopo |
|---|---|---|---|
| **D1** | Front-end do painel | **Inertia + Vue 3** | Painel como SPA PWA. Site público e área do cliente seguem em Blade + Livewire |
| **D2** | Banco | **PostgreSQL 16** | JSONB para configurações e seções do site |
| **D3** | Quem recebe o dinheiro dos clientes | **Chave Asaas própria da profissional** | Dinheiro cai direto na conta dela. Agência sem comissão sobre vendas, receita só pela mensalidade. Ver 6.2 T9 |
| **D4** | Site público | **Seções configuráveis** | Site de uma página com templates. Ver 6.2 T17 |
| **D5** | Conteúdo +18 no Asaas | **Confirmado com o Asaas** como conteúdo digital autorizado pela profissional no envio | Vault segue na Fase 5 pelo Asaas da profissional, com registro de autorização por upload |
| **D6** | Multi-profissional por tenant | **Modelar já, telas depois** | `staff_id` opcional nas tabelas desde a Fase 1. Telas de equipe após a paridade |
| **D7** | Migração | **Sem migração** | Plataforma começa do zero. Ver seção 14 |
| **D8** | Hospedagem | **VPS atual com Coolify**, código em `rdx2008/conteudo` | Ver seção 16 |
| **D10** | Chaves Evolution e Jitsi | **Mantidas**, só em variáveis de ambiente | Ver seção 12 |
| **D9** | Nota fiscal da mensalidade | **Fora desta versão** | Listado em "fora de escopo" |

---

## 19. Fora de escopo nesta versão

- Registro automático de domínio no Registro.br.
- App nativo iOS e Android (o painel é PWA).
- Emissão de nota fiscal.
- Importação de dados do WordPress.
- Comissão da agência sobre as vendas das profissionais.
- Editor visual livre de site.
- Marketplace com carrinho entre várias profissionais.
- Chat em tempo real entre cliente e profissional.
- Limites de uso por plano (quantidade de clientes, agendamentos). O legado decidiu que só ativo ou suspenso importa.

---

## 20. Riscos

| Risco | Impacto | Mitigação |
|---|---|---|
| Chave Asaas da profissional revogada, errada ou de conta bloqueada | Vendas dela param | Validação ao salvar, bloqueio do checkout em 401, alerta para ela e para o admin |
| Webhook não registrado na conta da profissional | Pagamentos não confirmam | Registro automático ao salvar a chave, checagem diária do webhook e reconciliação de cobranças pendentes via API |
| Perda da `APP_KEY` | Chaves Asaas das profissionais ilegíveis | Backup da `APP_KEY` fora do servidor |
| Saldos e clientes não migrados | Atrito com profissionais e clientes atuais | Combinar com cada profissional antes de desligar o WordPress, cupom de transição |
| VPS compartilhada com Jitsi e Evolution | Lentidão nas chamadas de vídeo | Medir antes da Fase 6, separar a aplicação se faltar folga |
| Vazamento entre tenants | Grave, jurídico | Global scope obrigatório, teste que varre models, testes de isolamento por endpoint |
| Cobrança duplicada | Financeiro e confiança | Idempotência por chave, lock por tenant no ciclo, `webhook_events` com `external_id` único |
| Evolution API instável ou bloqueio do WhatsApp | Notificações falham | Fila com retry, e-mail como fallback, limite de envio por minuto |
| Escopo grande para uma pessoa | Atraso | Fases com entrega usável, paridade antes de novidade |
| Chaves do legado mantidas e ainda presentes no zip do plugin | Uso indevido por quem tiver o zip | Zip fora de qualquer repositório, chaves só no Coolify, gitleaks na CI |
| Repositório público | Segredo publicado por engano | `.env` no `.gitignore`, gitleaks no pre-commit e na CI |
| SSL de domínio próprio no Traefik do Coolify | Domínio da profissional sem HTTPS | Validar na Fase 0, alternativa com proxy Caddy |
