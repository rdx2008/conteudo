<?php

namespace App\Domains\Messaging;

use App\Models\MessageTemplate;

/**
 * Catálogo de mensagens (escopo T14 e P13). Os textos padrão são os do
 * legado. As mensagens da agenda podem ser reescritas pela profissional
 * no painel; as da agência são fixas.
 *
 * Variáveis entre chaves: {cliente}, {servico}, {data}, {hora}, ...
 * Negrito no estilo do WhatsApp (*texto*); no e-mail vira **texto**.
 */
final class Templates
{
    /** Variáveis da agenda, com a explicação mostrada no editor. */
    public const BOOKING_VARIABLES = [
        'cliente' => 'Nome do cliente',
        'servico' => 'Serviço',
        'data' => 'Data (ex.: qua, 02/12)',
        'hora' => 'Horário (ex.: 14:30)',
        'duracao' => 'Duração (ex.: 1h30)',
        'valor' => 'Valor do serviço',
        'profissional' => 'Seu nome no site',
        'link' => 'Link do agendamento (pagar, confirmar ou ver)',
        'motivo' => 'Motivo informado (recusa ou cancelamento)',
        'numero' => 'Número do agendamento',
        'produto' => 'Produto comprado (pacote, VIP ou pack)',
        'plano' => 'Plano VIP',
        'saida' => 'Link para a cliente parar de receber avisos',
    ];

    /**
     * @var array<string, array{label: string, audience: string, editable: bool, subject: string, body: string}>
     */
    public const CATALOG = [
        // Agenda: para o cliente (instância da profissional).
        'booking.created.customer' => [
            'label' => 'Agendamento recebido',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Agendamento recebido',
            'body' => "✅ *Agendamento Recebido!*\n\nOlá, {cliente}! Seu agendamento foi recebido com sucesso.\n\n💆 {servico}\n📅 {data} às {hora}\n⏱ Duração: {duracao}\n\nAguarde a confirmação. Você será notificado(a)!\n\nAcompanhe: {link}",
        ],
        'booking.awaiting_payment.customer' => [
            'label' => 'Aguardando pagamento',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Finalize o pagamento do seu agendamento',
            'body' => "💳 *Falta pouco!*\n\nOlá, {cliente}! Seu horário está reservado:\n\n💆 {servico}\n📅 {data} às {hora}\n💰 {valor}\n\nFinalize o pagamento para garantir o horário:\n{link}",
        ],
        'booking.confirmed.customer' => [
            'label' => 'Agendamento confirmado',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Agendamento confirmado',
            'body' => "🎉 *Agendamento Confirmado!*\n\nOlá, {cliente}!\n\nSeu agendamento foi *confirmado*:\n💆 {servico}\n📅 {data} às {hora}\n⏱ {duracao}\nProfissional: {profissional}\n\nTe esperamos! 😊\n\n{link}",
        ],
        'booking.rejected.customer' => [
            'label' => 'Agendamento recusado',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Agendamento não confirmado',
            'body' => "😔 *Agendamento não Confirmado*\n\nOlá, {cliente}.\nInfelizmente não foi possível confirmar seu agendamento de {data} às {hora}.\n\nSe você pagou ou usou créditos, o valor voltou como crédito na sua carteira. Tente outro horário!",
        ],
        'booking.cancelled.customer' => [
            'label' => 'Agendamento cancelado',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Agendamento cancelado',
            'body' => "❌ *Agendamento Cancelado*\n\nOlá, {cliente}.\nSeu agendamento de {data} às {hora} foi cancelado.\n\nSe usou créditos, o que couber pela política foi devolvido à sua carteira.\nAgende novamente quando desejar!",
        ],
        'booking.completed.customer' => [
            'label' => 'Atendimento concluído',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Obrigado pela visita',
            'body' => "💆 *Sessão Concluída!*\n\nObrigado, {cliente}! Esperamos que tenha aproveitado.\nAgende sua próxima sessão quando quiser! 😊",
        ],
        'booking.proposed.customer' => [
            'label' => 'Novo horário proposto',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Proposta de novo horário',
            'body' => "🔄 *Proposta de novo horário*\n\nOlá, {cliente}! {profissional} propôs mudar seu agendamento de {servico} para:\n\n📅 {data} às {hora}\n\nAceite ou cancele pelo link:\n{link}",
        ],
        'booking.rescheduled.customer' => [
            'label' => 'Agendamento remarcado',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Agendamento remarcado',
            'body' => "📅 *Agendamento Remarcado*\n\nOlá, {cliente}! Seu agendamento de {servico} agora é:\n\n📅 {data} às {hora}\n\n{link}",
        ],
        'booking.reminder.customer' => [
            'label' => 'Lembrete com confirmação de presença',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Lembrete do seu agendamento',
            'body' => "⏰ *Lembrete de Agendamento*\n\nOlá, {cliente}!\nLembrando do seu agendamento:\n\n💆 {servico}\n📅 {data} às {hora}\n\nPor favor, confirme sua presença pelo link:\n{link}\n\nTe esperamos! 😊",
        ],

        // Agenda: para a profissional (WhatsApp da agência, para tocar no celular dela).
        'booking.created.professional' => [
            'label' => 'Novo agendamento (para você)',
            'audience' => 'professional',
            'editable' => true,
            'subject' => 'Novo agendamento',
            'body' => "📋 *Novo Agendamento {numero}*\n\n👤 Cliente: {cliente}\n💆 Serviço: {servico}\n📅 Data: {data}\n🕐 Horário: {hora}\n⏱ Duração: {duracao}\n💰 Valor: {valor}\n\n{link}",
        ],
        'booking.cancelled.professional' => [
            'label' => 'Cancelamento (para você)',
            'audience' => 'professional',
            'editable' => true,
            'subject' => 'Agendamento cancelado',
            'body' => "❌ Agendamento {numero} de {cliente} ({data} {hora}) foi *cancelado*.\n{motivo}",
        ],
        'booking.client_confirmed.professional' => [
            'label' => 'Cliente confirmou presença (para você)',
            'audience' => 'professional',
            'editable' => true,
            'subject' => 'Presença confirmada',
            'body' => '👍 {cliente} confirmou presença em {data} às {hora} ({servico}).',
        ],

        // Vendas: para o cliente (instância da profissional).
        'purchase.confirmed.customer' => [
            'label' => 'Compra confirmada',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Compra confirmada',
            'body' => '✅ *Compra confirmada!*

Olá, {cliente}! Recebemos o pagamento de *{produto}* ({valor}).

Acesse sua área para usar:
{link}',
        ],
        'vip.expiring.customer' => [
            'label' => 'VIP vence em 7 dias',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Seu VIP vence em breve',
            'body' => '⭐ Olá, {cliente}! Seu VIP *{plano}* vence em {data}.

Renove para não perder o acesso:
{link}',
        ],
        'customer.reactivation' => [
            'label' => 'Convite para voltar (clientes que sumiram)',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Sentimos a sua falta',
            'body' => "💆 Olá, {cliente}! Faz um tempinho que não nos vemos.\n\nQue tal reservar um horário com {profissional}? É rapidinho:\n{link}\n\nPara não receber mais avisos como este: {saida}",
        ],
        'customer.campaign' => [
            'label' => 'Campanha da profissional',
            'audience' => 'customer',
            'editable' => false,
            'subject' => 'Novidade de {profissional}',
            'body' => "{mensagem}\n\nPara não receber mais avisos como este: {saida}",
        ],
        'customer.waitlist' => [
            'label' => 'Abriu um horário (lista de espera)',
            'audience' => 'customer',
            'editable' => true,
            'subject' => 'Abriu um horário para você',
            'body' => "🔔 Olá, {cliente}! Abriu um horário de *{servico}* em {data}.\n\nReserve antes que acabe:\n{link}",
        ],
        'customer.login' => [
            'label' => 'Link de acesso do cliente',
            'audience' => 'customer',
            'editable' => false,
            'subject' => 'Seu link de acesso',
            'body' => '🔐 Seu link de acesso à área do cliente de {profissional}:
{link}

Vale por 30 minutos. Se não foi você que pediu, ignore esta mensagem.',
        ],

        // Agência → profissional (fixas).
        'platform.invoice_created' => [
            'label' => 'Mensalidade gerada',
            'audience' => 'professional',
            'editable' => false,
            'subject' => 'Sua mensalidade está disponível',
            'body' => "🧾 *Mensalidade {numero}*\n\nOlá, {nome}! A mensalidade de {valor} vence em {vencimento}.\n\nPague por Pix ou cartão:\n{link}",
        ],
        'platform.invoice_due_3' => [
            'label' => 'Mensalidade vence em 3 dias',
            'audience' => 'professional',
            'editable' => false,
            'subject' => 'Sua mensalidade vence em 3 dias',
            'body' => "⏳ Olá, {nome}! A mensalidade {numero} ({valor}) vence em 3 dias, em {vencimento}.\n\n{link}",
        ],
        'platform.invoice_due_1' => [
            'label' => 'Mensalidade vence amanhã',
            'audience' => 'professional',
            'editable' => false,
            'subject' => 'Sua mensalidade vence amanhã',
            'body' => "⏰ Olá, {nome}! A mensalidade {numero} ({valor}) vence *amanhã*.\n\n{link}",
        ],
        'platform.invoice_overdue' => [
            'label' => 'Mensalidade em atraso',
            'audience' => 'professional',
            'editable' => false,
            'subject' => 'Mensalidade em atraso',
            'body' => "⚠️ Olá, {nome}! A mensalidade {numero} venceu em {vencimento} e ainda não consta como paga.\n\nSeu site continua no ar por {carencia} dias. Regularize para não ser suspenso:\n{link}",
        ],
        'platform.suspended' => [
            'label' => 'Conta suspensa',
            'audience' => 'professional',
            'editable' => false,
            'subject' => 'Sua conta foi suspensa',
            'body' => "🔒 Olá, {nome}. Sua conta foi *suspensa* por falta de pagamento e o site saiu do ar.\n\nAssim que o pagamento for confirmado, tudo volta sozinho:\n{link}",
        ],
        'platform.reactivated' => [
            'label' => 'Conta reativada',
            'audience' => 'professional',
            'editable' => false,
            'subject' => 'Sua conta está ativa',
            'body' => "✅ Olá, {nome}! Pagamento confirmado. Sua conta está *ativa* e o site já está no ar.\n\n{link}",
        ],
        'platform.monthly_report' => [
            'label' => 'Relatório mensal',
            'audience' => 'professional',
            'editable' => false,
            'subject' => 'Seu resumo de {mes}',
            'body' => "📊 *Resumo de {mes}*\n\n✅ Atendimentos: {atendimentos}\n💰 Faturamento: {faturamento}\n🚫 Faltas: {faltas}\n❌ Cancelamentos: {cancelamentos}\n⭐ Cliente mais frequente: {top_cliente}\n\nBom mês! 💆",
        ],

        // Agência → admin.
        'platform.payment_received.admin' => [
            'label' => 'Mensalidade paga (admin)',
            'audience' => 'admin',
            'editable' => false,
            'subject' => 'Mensalidade paga: {nome}',
            'body' => '💰 Mensalidade {numero} de {nome} paga ({valor}).',
        ],
        // Contato de confiança (WhatsApp da agência). Textos fixos: é segurança.
        'safety.started.contact' => [
            'label' => 'Atendimento começou (contato de confiança)',
            'audience' => 'contact',
            'editable' => false,
            'subject' => 'Atendimento de {profissional} começou',
            'body' => '🛡️ Olá, {contato}! *{profissional}* começou um atendimento agora.

🕐 {inicio} às {fim}
👤 Cliente: {cliente}
{local}

Se ela não avisar que terminou até *{prazo}*, você recebe um alerta aqui.',
        ],
        'safety.ok.contact' => [
            'label' => 'Terminou e está bem (contato de confiança)',
            'audience' => 'contact',
            'editable' => false,
            'subject' => '{profissional} está bem',
            'body' => '✅ {profissional} avisou que terminou o atendimento das {inicio} e está tudo bem.',
        ],
        'safety.alert.contact' => [
            'label' => 'Não confirmou (contato de confiança)',
            'audience' => 'contact',
            'editable' => false,
            'subject' => 'ALERTA: {profissional} não confirmou',
            'body' => '🚨 *ALERTA*

{profissional} não avisou que terminou o atendimento das {inicio} às {fim}.

👤 Cliente: {cliente}
{local}

Tente falar com ela agora. Se não conseguir, procure ajuda (Polícia: 190).',
        ],
        'safety.help.contact' => [
            'label' => 'Pediu ajuda (contato de confiança)',
            'audience' => 'contact',
            'editable' => false,
            'subject' => 'URGENTE: {profissional} pediu ajuda',
            'body' => '🆘 *URGENTE*

{profissional} tocou em *Preciso de ajuda* durante o atendimento das {inicio}.

👤 Cliente: {cliente}
{local}

Ligue para ela agora. Se não conseguir, ligue 190.',
        ],
        'safety.link.professional' => [
            'label' => 'Link de segurança do atendimento (para você)',
            'audience' => 'professional',
            'editable' => false,
            'subject' => 'Seu atendimento começou',
            'body' => '🛡️ Atendimento das {inicio} com {cliente} começou. {contato} está acompanhando.

Quando terminar, ou se precisar de ajuda, toque aqui:
{link}',
        ],
        'safety.reminder.professional' => [
            'label' => 'Lembrete para confirmar que está bem (para você)',
            'audience' => 'professional',
            'editable' => false,
            'subject' => 'Está tudo bem?',
            'body' => '⏰ O atendimento das {inicio} já deveria ter terminado. Está tudo bem?

Confirme até {prazo} para {contato} não receber um alerta:
{link}',
        ],
        // Anúncios: "me avise quando estiver disponível" (WhatsApp da agência).
        'directory.alert.confirm' => [
            'label' => 'Confirmar aviso de disponibilidade',
            'audience' => 'customer',
            'editable' => false,
            'subject' => 'Confirme o aviso',
            'body' => "🔔 Você pediu para ser avisado quando *{anuncio}* estiver disponível.\n\nPara confirmar, toque no link:\n{link}\n\nSe não foi você, ignore esta mensagem.",
        ],
        'directory.alert.available' => [
            'label' => 'Ela está disponível agora',
            'audience' => 'customer',
            'editable' => false,
            'subject' => '{anuncio} está disponível',
            'body' => "🟢 *{anuncio}* está disponível agora.\n\nVeja o perfil e chame:\n{link}\n\nPara parar estes avisos: {saida}",
        ],
        'whatsapp.test' => [
            'label' => 'Mensagem de teste',
            'audience' => 'professional',
            'editable' => false,
            'subject' => 'Teste',
            'body' => '✅ Teste da plataforma: seu WhatsApp está conectado e enviando mensagens.',
        ],
    ];

    /** @return array<string, array{label: string, audience: string, editable: bool, subject: string, body: string}> */
    public static function editable(): array
    {
        return array_filter(self::CATALOG, fn (array $t): bool => $t['editable']);
    }

    public static function exists(string $key): bool
    {
        return isset(self::CATALOG[$key]);
    }

    /** Texto em uso: o editado pela profissional ou o padrão. Precisa do tenant no contexto para ler o editado. */
    public static function body(string $key, bool $withOverride = true): string
    {
        $default = self::CATALOG[$key]['body'];

        if (! $withOverride || ! self::CATALOG[$key]['editable']) {
            return $default;
        }

        $custom = MessageTemplate::query()->where('key', $key)->value('body');

        return is_string($custom) && trim($custom) !== '' ? $custom : $default;
    }

    public static function subject(string $key): string
    {
        return self::CATALOG[$key]['subject'];
    }

    /**
     * Troca {variavel} pelo valor. Variável desconhecida fica como está;
     * linhas que ficam vazias por variável sem valor somem.
     *
     * @param  array<string, string|int|null>  $vars
     */
    public static function render(string $text, array $vars): string
    {
        $out = (string) preg_replace_callback('/\{([a-z_]+)\}/', function (array $m) use ($vars): string {
            return array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0];
        }, $text);

        // Linha que só tinha uma variável vazia não deixa buraco.
        $out = (string) preg_replace("/\n{3,}/", "\n\n", $out);

        return trim($out);
    }
}
