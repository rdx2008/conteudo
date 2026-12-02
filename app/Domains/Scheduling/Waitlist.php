<?php

namespace App\Domains\Scheduling;

use App\Domains\Messaging\Messenger;
use App\Domains\Messaging\Outgoing;
use App\Domains\Messaging\Templates;
use App\Domains\Messaging\WhatsAppInstances;
use App\Models\Customer;
use App\Models\Service;
use App\Models\WaitlistEntry;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Lista de espera (Fase 11): a cliente que não achou horário pede aviso;
 * quando um horário do mesmo serviço e dia abre (cancelamento, prazo de
 * pagamento vencido, recusa ou remarcação), as primeiras da fila recebem o
 * link para reservar. Roda no contexto do tenant (CurrentTenant).
 */
final class Waitlist
{
    /** Quantas da fila são avisadas por horário que abre. */
    public const NOTIFY_LIMIT = 3;

    /** Pedidos em espera por serviço e dia, para a fila não crescer sem limite. */
    public const MAX_PER_DAY = 30;

    public function __construct(
        private readonly CurrentTenant $current,
        private readonly Messenger $messenger,
        private readonly WhatsAppInstances $instances,
    ) {}

    /**
     * Entra na fila. Pedir de novo o mesmo serviço e dia só renova o pedido.
     */
    public function join(Customer $customer, Service $service, string $day): WaitlistEntry
    {
        $tenant = $this->current->getOrFail();
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $day, $tenant->timezone);
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();

        if ($date === null || $date->lt($today)) {
            throw ValidationException::withMessages(['date' => 'Escolha uma data a partir de hoje.']);
        }

        if (! $service->is_active) {
            throw ValidationException::withMessages(['service_id' => 'Este serviço não está disponível.']);
        }

        $existing = WaitlistEntry::query()
            ->where('customer_id', $customer->id)->where('service_id', $service->id)->whereDate('day', $date->toDateString())
            ->first();

        if ($existing !== null) {
            $existing->forceFill(['status' => WaitlistEntry::WAITING, 'notified_at' => null])->save();

            return $existing;
        }

        $queue = WaitlistEntry::query()->where('service_id', $service->id)->whereDate('day', $date->toDateString())->count();

        if ($queue >= self::MAX_PER_DAY) {
            throw ValidationException::withMessages(['date' => 'A lista de espera deste dia está cheia.']);
        }

        return WaitlistEntry::query()->create([
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'day' => $date->toDateString(),
        ]);
    }

    /**
     * Um horário do serviço abriu: avisa as primeiras da fila daquele dia,
     * se de fato há horário livre. Nunca lança (roda depois do commit).
     */
    public function slotFreed(Service $service, CarbonInterface $start): int
    {
        try {
            return $this->notifyQueue($service, $start);
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    private function notifyQueue(Service $service, CarbonInterface $start): int
    {
        $tenant = $this->current->getOrFail();
        $day = CarbonImmutable::instance($start)->setTimezone($tenant->timezone)->startOfDay();

        if ($day->lt(CarbonImmutable::now($tenant->timezone)->startOfDay())) {
            return 0;
        }

        $entries = WaitlistEntry::query()
            ->with('customer')
            ->where('service_id', $service->id)
            ->whereDate('day', $day->toDateString())
            ->where('status', WaitlistEntry::WAITING)
            ->orderBy('id')
            ->limit(self::NOTIFY_LIMIT)
            ->get();

        if ($entries->isEmpty() || Availability::for($tenant)->slots($service, $day->toDateString()) === []) {
            return 0;
        }

        $sent = 0;
        $instance = $this->instances->sendingInstance($tenant);

        foreach ($entries as $entry) {
            $customer = $entry->customer;

            if ($customer->is_blocked || $customer->anonymized_at !== null) {
                continue;
            }

            $vars = [
                'cliente' => Str::before(trim($customer->name), ' ') ?: $customer->name,
                'profissional' => $tenant->name,
                'servico' => $service->name,
                'data' => $day->translatedFormat('l, d/m'),
                'link' => $tenant->url('/agendar').'?'.http_build_query(['servico' => $service->id, 'data' => $day->toDateString()]),
            ];

            // Pedido da própria cliente: sai por WhatsApp e, sem ele, por e-mail.
            $this->messenger->deliver(new Outgoing(
                event: 'customer.waitlist',
                audience: 'customer',
                body: Templates::render(Templates::body('customer.waitlist'), $vars),
                subjectLine: Templates::render(Templates::subject('customer.waitlist'), $vars).' · '.$tenant->name,
                tenantId: $tenant->id,
                phone: $customer->whatsappPhone() ?? $customer->phone,
                email: $customer->email,
                instance: $instance,
                actionUrl: $vars['link'],
                subject: $entry,
            ));

            $entry->forceFill(['status' => WaitlistEntry::NOTIFIED, 'notified_at' => now()])->save();
            $sent++;
        }

        return $sent;
    }
}
