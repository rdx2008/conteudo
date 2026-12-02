<?php

namespace App\Domains\Messaging;

use App\Domains\Monetization\CustomerAuth;
use App\Domains\Platform\Audit;
use App\Enums\BookingStatus;
use App\Enums\MessageStatus;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\Tenant;
use App\Support\Phone;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reativação e campanhas por WhatsApp (Fase 11). Só vai mensagem para quem
 * aceitou receber pelo WhatsApp e não pediu para parar; cada mensagem leva
 * o link para sair; a mesma cliente não recebe duas mensagens de marketing
 * em menos de {@see self::COOLDOWN_DAYS} dias; e há teto por campanha e por
 * dia, para proteger o número da profissional de bloqueio.
 *
 * Roda no contexto do tenant (CurrentTenant).
 */
final class Campaigns
{
    public const SEGMENTS = [
        'inactive_30' => 'Sem atendimento há 30 dias ou mais',
        'inactive_60' => 'Sem atendimento há 60 dias ou mais',
        'inactive_90' => 'Sem atendimento há 90 dias ou mais',
        'all' => 'Todas as clientes já atendidas',
    ];

    /** Máximo de clientes por campanha. */
    public const MAX_RECIPIENTS = 200;

    /** Máximo de convites automáticos de reativação por dia. */
    public const REACTIVATION_PER_DAY = 20;

    /** Dias sem receber outra mensagem de marketing. */
    public const COOLDOWN_DAYS = 21;

    private const MARKETING_EVENTS = ['customer.campaign', 'customer.reactivation'];

    public function __construct(
        private readonly Messenger $messenger,
        private readonly WhatsAppInstances $instances,
        private readonly CurrentTenant $current,
        private readonly CustomerAuth $auth,
    ) {}

    /**
     * Clientes que podem receber agora, do grupo escolhido.
     *
     * @return Collection<int, Customer>
     */
    public function recipients(string $segment, ?int $limit = null): Collection
    {
        // Os grupos da campanha manual são 30, 60, 90 e todas; a reativação
        // automática também aceita 45 dias.
        abort_unless(array_key_exists($segment, self::SEGMENTS) || $segment === 'inactive_45', 422);

        $tenant = $this->current->getOrFail();
        $recent = MessageLog::query()
            ->where('tenant_id', $tenant->id)
            ->where('subject_type', (new Customer)->getMorphClass())
            ->whereIn('event', self::MARKETING_EVENTS)
            ->where('created_at', '>=', now()->subDays(self::COOLDOWN_DAYS))
            ->pluck('subject_id');

        $query = Customer::query()
            ->whereNull('anonymized_at')
            ->where('is_blocked', false)
            ->whereNotNull('whatsapp_consent_at')
            ->whereNull('whatsapp_opt_out_at')
            ->whereNotNull('phone')
            ->whereNotIn('id', $recent)
            ->whereHas('bookings', fn (Builder $b) => $b->where('status', BookingStatus::Completed));

        if (str_starts_with($segment, 'inactive_')) {
            $cutoff = now()->subDays((int) Str::after($segment, 'inactive_'));

            $query->whereDoesntHave('bookings', fn (Builder $b) => $b->where('status', BookingStatus::Completed)->where('starts_at', '>=', $cutoff))
                // Quem já tem horário marcado não precisa de convite.
                ->whereDoesntHave('bookings', fn (Builder $b) => $b->whereIn('status', BookingStatus::activeValues())->where('starts_at', '>=', now()));
        }

        $eligible = $query->orderBy('id')
            ->get()
            ->filter(fn (Customer $c): bool => Phone::whatsapp($c->phone) !== null)
            ->values();

        return $limit !== null ? $eligible->take($limit)->values() : $eligible;
    }

    public function count(string $segment): int
    {
        return $this->recipients($segment)->count();
    }

    /** Já saiu uma campanha hoje (no fuso da profissional)? Uma por dia. */
    public function sentToday(): bool
    {
        $tz = $this->current->getOrFail()->timezone;

        return Campaign::query()->where('created_at', '>=', CarbonImmutable::now($tz)->startOfDay()->utc())->exists();
    }

    /**
     * Envia a campanha. {cliente}, {profissional} e {link} (o agendamento)
     * podem ser usados no texto.
     */
    public function send(string $segment, string $body, ?int $userId = null): Campaign
    {
        $tenant = $this->current->getOrFail();
        $body = trim($body);

        if (mb_strlen($body) < 10 || mb_strlen($body) > 800) {
            throw ValidationException::withMessages(['body' => 'Escreva a mensagem com 10 a 800 caracteres.']);
        }

        $instance = $this->instances->sendingInstance($tenant);

        if ($instance === null) {
            throw ValidationException::withMessages(['body' => 'Conecte o seu WhatsApp antes de enviar campanhas.']);
        }

        if ($this->sentToday()) {
            throw ValidationException::withMessages(['body' => 'Você já enviou uma campanha hoje. Para proteger o seu número, o limite é de uma por dia.']);
        }

        $recipients = $this->recipients($segment, self::MAX_RECIPIENTS);

        if ($recipients->isEmpty()) {
            throw ValidationException::withMessages(['segment' => 'Nenhuma cliente deste grupo pode receber agora.']);
        }

        $campaign = Campaign::query()->create(['segment' => $segment, 'body' => $body, 'total' => $recipients->count(), 'created_by' => $userId]);

        foreach ($recipients as $customer) {
            $vars = $this->vars($tenant, $customer);
            $text = Templates::render($body, $vars);

            $this->messenger->deliver(new Outgoing(
                event: 'customer.campaign',
                audience: 'customer',
                body: Templates::render(Templates::body('customer.campaign', false), [...$vars, 'mensagem' => $text]),
                subjectLine: Templates::render(Templates::subject('customer.campaign'), $vars),
                tenantId: $tenant->id,
                phone: $customer->whatsappPhone(),
                // Só WhatsApp: marketing por e-mail exigiria outro consentimento.
                email: null,
                instance: $instance,
                actionUrl: $vars['link'],
                subject: $customer,
                campaignId: $campaign->id,
            ));
        }

        app(Audit::class)->record('campaign.sent', $campaign, after: ['grupo' => $segment, 'clientes' => $campaign->total]);

        return $campaign;
    }

    /** Convites automáticos para quem sumiu. Devolve quantos saíram. */
    public function reactivate(Tenant $tenant): int
    {
        $settings = MessagingSettings::for($tenant);
        $instance = $this->instances->sendingInstance($tenant);

        if (! $settings->reactivation() || ! $settings->notifyCustomer() || $instance === null) {
            return 0;
        }

        $today = MessageLog::query()
            ->where('tenant_id', $tenant->id)
            ->where('event', 'customer.reactivation')
            ->where('created_at', '>=', CarbonImmutable::now($tenant->timezone)->startOfDay()->utc())
            ->count();

        $room = self::REACTIVATION_PER_DAY - $today;

        if ($room <= 0) {
            return 0;
        }

        $sent = 0;

        foreach ($this->recipients('inactive_'.$settings->reactivationDays(), $room) as $customer) {
            $vars = $this->vars($tenant, $customer);

            $this->messenger->deliver(new Outgoing(
                event: 'customer.reactivation',
                audience: 'customer',
                body: Templates::render(Templates::body('customer.reactivation'), $vars),
                subjectLine: Templates::render(Templates::subject('customer.reactivation'), $vars),
                tenantId: $tenant->id,
                phone: $customer->whatsappPhone(),
                email: null,
                instance: $instance,
                actionUrl: $vars['link'],
                subject: $customer,
            ));
            $sent++;
        }

        return $sent;
    }

    /**
     * Resultado de uma campanha: quantas saíram, estão na fila ou falharam.
     *
     * @return array{queued: int, sent: int, failed: int}
     */
    public function results(Campaign $campaign): array
    {
        $counts = MessageLog::query()->where('campaign_id', $campaign->id)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $n = fn (MessageStatus $s): int => (int) ($counts[$s->value] ?? 0);

        return ['queued' => $n(MessageStatus::Queued), 'sent' => $n(MessageStatus::Sent), 'failed' => $n(MessageStatus::Failed) + $n(MessageStatus::Skipped)];
    }

    /** @return array{cliente: string, profissional: string, link: string, saida: string} */
    private function vars(Tenant $tenant, Customer $customer): array
    {
        return [
            'cliente' => Str::before(trim($customer->name), ' ') ?: $customer->name,
            'profissional' => $tenant->name,
            'link' => $tenant->url('/agendar'),
            // A cliente entra na conta dela e desliga o WhatsApp em um toque.
            'saida' => $this->auth->loginUrl($customer, '/conta', 60 * 24 * 30),
        ];
    }
}
