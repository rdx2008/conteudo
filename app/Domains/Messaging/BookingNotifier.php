<?php

namespace App\Domains\Messaging;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\MessageStatus;
use App\Models\Booking;
use App\Models\Tenant;
use App\Support\Money;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Mensagens da agenda (escopo T14 e T15), as mesmas do legado.
 *
 * Para o cliente: pelo WhatsApp da profissional (ou e-mail).
 * Para a profissional: pelo WhatsApp da agência, para tocar no celular
 * dela (mensagem do próprio número para si mesma não notifica).
 *
 * Roda no contexto do tenant do agendamento. Nunca lança: falha de
 * mensagem não pode desfazer a operação da agenda.
 */
final class BookingNotifier
{
    public function __construct(
        private readonly Messenger $messenger,
        private readonly WhatsAppInstances $instances,
        private readonly CurrentTenant $current,
    ) {}

    public function created(Booking $booking): void
    {
        $this->safely(function () use ($booking): void {
            $customerEvent = match ($booking->status) {
                BookingStatus::PendingPayment => 'booking.awaiting_payment.customer',
                BookingStatus::Confirmed => 'booking.confirmed.customer',
                default => 'booking.created.customer',
            };

            $this->toCustomer($booking, $customerEvent);

            // Criado por ela mesma no painel: não precisa avisar.
            if ($booking->source !== BookingSource::Panel) {
                $this->toProfessional($booking, 'booking.created.professional');
            }
        });
    }

    /** Depois de cada mudança de estado (BookingService::transition). */
    public function changed(Booking $booking, BookingStatus $from, BookingStatus $to, bool $byCustomer = false): void
    {
        $this->safely(function () use ($booking, $from, $to, $byCustomer): void {
            match (true) {
                $to === BookingStatus::Confirmed && $from !== BookingStatus::ReschedulingPending => $this->toCustomer($booking, 'booking.confirmed.customer'),
                $to === BookingStatus::Confirmed => $this->toCustomer($booking, 'booking.rescheduled.customer'),
                $to === BookingStatus::Pending && $from === BookingStatus::PendingPayment => $this->toCustomer($booking, 'booking.created.customer'),
                $to === BookingStatus::Rejected => $this->toCustomer($booking, 'booking.rejected.customer'),
                $to === BookingStatus::Completed => $this->toCustomer($booking, 'booking.completed.customer'),
                $to === BookingStatus::ReschedulingPending => $this->toCustomer($booking, 'booking.proposed.customer'),
                $to === BookingStatus::Cancelled, $to === BookingStatus::Expired => $this->cancelled($booking, $byCustomer),
                default => null,
            };
        });
    }

    public function rescheduled(Booking $booking): void
    {
        $this->safely(fn () => $this->toCustomer($booking, 'booking.rescheduled.customer'));
    }

    /** Lembrete com link de confirmação de presença. Devolve se saiu por algum canal. */
    public function reminder(Booking $booking): bool
    {
        $sent = false;

        $this->safely(function () use ($booking, &$sent): void {
            $sent = $this->toCustomer($booking, 'booking.reminder.customer');
        });

        return $sent;
    }

    public function clientConfirmed(Booking $booking): void
    {
        $this->safely(fn () => $this->toProfessional($booking, 'booking.client_confirmed.professional'));
    }

    private function cancelled(Booking $booking, bool $notifyProfessional): void
    {
        $this->toCustomer($booking, 'booking.cancelled.customer');

        if ($notifyProfessional) {
            $this->toProfessional($booking, 'booking.cancelled.professional');
        }
    }

    private function toCustomer(Booking $booking, string $event): bool
    {
        $tenant = $this->current->getOrFail();

        if (! MessagingSettings::for($tenant)->notifyCustomer()) {
            return false;
        }

        $booking->loadMissing(['customer', 'service']);
        $customer = $booking->customer;
        $link = $this->linkFor($tenant, $booking, $event);
        $vars = $this->vars($tenant, $booking, $event, $link);

        $log = $this->messenger->deliver(new Outgoing(
            event: $event,
            audience: 'customer',
            body: Templates::render(Templates::body($event), $vars),
            subjectLine: Templates::render(Templates::subject($event), $vars).' · '.$tenant->name,
            tenantId: $tenant->id,
            phone: $customer->whatsappPhone(),
            email: $customer->email,
            instance: $this->instances->sendingInstance($tenant),
            actionUrl: $link,
            subject: $booking,
        ));

        return $log->status !== MessageStatus::Skipped;
    }

    private function toProfessional(Booking $booking, string $event): void
    {
        $tenant = $this->current->getOrFail();

        if (! MessagingSettings::for($tenant)->notifyProfessional()) {
            return;
        }

        $booking->loadMissing(['customer', 'service']);
        $link = $tenant->url('/painel/agenda/'.$booking->id);
        $vars = $this->vars($tenant, $booking, $event, $link);

        $this->messenger->deliver(new Outgoing(
            event: $event,
            audience: 'professional',
            body: Templates::render(Templates::body($event), $vars),
            subjectLine: Templates::render(Templates::subject($event), $vars),
            tenantId: $tenant->id,
            phone: $tenant->whatsapp,
            email: $tenant->loadMissing('owner')->owner?->email,
            instance: WhatsAppInstances::platformInstance(),
            actionUrl: $link,
            subject: $booking,
        ));
    }

    private function linkFor(Tenant $tenant, Booking $booking, string $event): string
    {
        return $event === 'booking.reminder.customer'
            ? $tenant->url('/confirmar/'.$booking->manage_token)
            : $tenant->url('/reserva/'.$booking->manage_token);
    }

    /** @return array<string, string> */
    private function vars(Tenant $tenant, Booking $booking, string $event, string $link): array
    {
        // Na proposta, a data da mensagem é a do novo horário.
        $when = $event === 'booking.proposed.customer' && $booking->proposed_starts_at !== null
            ? $booking->proposed_starts_at
            : $booking->starts_at;

        $local = $this->local($when, $tenant->timezone);

        return [
            'cliente' => $booking->customer->name,
            'servico' => $booking->service->name,
            'data' => $local->isoFormat('ddd, DD/MM'),
            'hora' => $local->format('H:i'),
            'duracao' => Money::duration($booking->durationMinutes()),
            'valor' => Money::brl($booking->price_cents),
            'profissional' => $tenant->name,
            'link' => $link,
            'motivo' => $booking->cancel_reason !== null && $booking->cancel_reason !== '' ? 'Motivo: '.$booking->cancel_reason : '',
            'numero' => '#'.$booking->id,
        ];
    }

    private function local(CarbonInterface $at, string $tz): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone($tz);
    }

    private function safely(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
