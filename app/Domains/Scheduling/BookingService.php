<?php

namespace App\Domains\Scheduling;

use App\Domains\Messaging\BookingNotifier;
use App\Domains\Payments\Checkout;
use App\Domains\Safety\SafetyCheckIns;
use App\Domains\Video\VideoSessions;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\WalletEntryType;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Regras de agendamento (escopo T5, T6 e seção 8.2).
 *
 * Toda mudança de estado passa por transition(), que valida o caminho
 * pela tabela do enum e grava o histórico. Toda saída que devolve valor
 * (recusa, cancelamento, falta, expiração) passa por settle(), que aplica
 * a retenção da política e lança na carteira. Devolução é sempre em
 * crédito, nunca em dinheiro.
 */
final class BookingService
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly Wallet $wallet,
    ) {}

    /**
     * @param  bool  $useCredit  Cobre o agendamento com o saldo do cliente.
     * @param  bool  $allowOutsideHours  Só no painel: aceita horário fora da grade
     *                                   (sobreposição continua proibida).
     */
    public function create(
        Customer $customer,
        Service $service,
        CarbonInterface $startsAt,
        BookingSource $source,
        bool $useCredit = false,
        bool $allowOutsideHours = false,
        ?int $actorId = null,
        ?string $notes = null,
    ): Booking {
        $tenant = $this->tenant();
        $settings = SchedulingSettings::for($tenant);
        $start = CarbonImmutable::instance($startsAt)->utc()->startOfMinute();
        $end = $start->addMinutes($service->duration_minutes);

        if ($customer->is_blocked) {
            // No site, mensagem neutra: não confirma quem está bloqueado.
            throw new SchedulingException($source === BookingSource::Site
                ? 'Não foi possível concluir o agendamento. Fale com a profissional.'
                : 'Este cliente está bloqueado para novos agendamentos.');
        }

        if (! $service->is_active && $source === BookingSource::Site) {
            throw new SchedulingException('Este serviço não está disponível.');
        }

        // Vídeo chamada é paga sempre com minutos da carteira de vídeo.
        if ($service->is_video) {
            $useCredit = true;
        }

        return DB::transaction(function () use ($tenant, $settings, $customer, $service, $start, $end, $source, $useCredit, $allowOutsideHours, $actorId, $notes): Booking {
            $this->lockAgenda($tenant);
            $this->assertSlot($tenant, $service, $start, $end, $source === BookingSource::Panel && $allowOutsideHours);

            $booking = Booking::query()->create([
                'customer_id' => $customer->id,
                'service_id' => $service->id,
                'starts_at' => $start,
                'ends_at' => $end,
                'status' => BookingStatus::Pending,
                'payment_status' => PaymentStatus::Unpaid,
                'price_cents' => $service->price_cents,
                'source' => $source,
                'notes' => $notes,
            ]);
            $booking->setRelation('customer', $customer);
            $booking->setRelation('service', $service);

            if ($useCredit) {
                $this->wallet->reserve($booking, $service->duration_minutes, $actorId);
                $booking->credit_minutes_used = $service->duration_minutes;
            }

            if ($service->is_video) {
                $booking->save();
                app(VideoSessions::class)->createFor($booking);
            }

            $status = match (true) {
                $source === BookingSource::Panel => BookingStatus::Confirmed,
                ! $booking->isCovered() && $settings->prepayRequired() => BookingStatus::PendingPayment,
                $settings->autoConfirm() => BookingStatus::Confirmed,
                default => BookingStatus::Pending,
            };

            $booking->status = $status;

            if ($status === BookingStatus::PendingPayment) {
                $booking->payment_due_at = CarbonImmutable::now()->utc()->addMinutes($settings->paymentWindowMinutes());
            }

            $booking->save();
            $this->log($booking, null, $status, $actorId, $source === BookingSource::Site ? 'Agendado pelo site' : 'Criado no painel');

            DB::afterCommit(fn () => app(BookingNotifier::class)->created($booking));

            return $booking;
        });
    }

    public function approve(Booking $booking, ?int $actorId = null): void
    {
        $this->transition($booking, BookingStatus::Confirmed, $actorId, 'Aprovado', from: [BookingStatus::Pending]);
    }

    public function reject(Booking $booking, ?int $actorId = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($booking, $actorId, $reason): void {
            $booking->cancel_reason = $reason;
            $note = $this->settle($booking, 0, 'Recusado');
            $this->transition($booking, BookingStatus::Rejected, $actorId, $this->join('Recusado', $reason, $note), from: [BookingStatus::Pending]);
        });
    }

    /**
     * Cancelamento. Pelo cliente, com menos antecedência que o mínimo,
     * retém o percentual da política. Pela profissional, ou quando ela
     * propôs outro horário, devolve tudo.
     */
    public function cancel(Booking $booking, ?int $actorId, bool $byCustomer, ?string $reason = null): void
    {
        $preview = $this->cancellationPreview($booking, $byCustomer);

        DB::transaction(function () use ($booking, $actorId, $byCustomer, $reason, $preview): void {
            $booking->cancel_reason = $reason;
            $note = $this->settle($booking, $preview['retention_percent'], 'Cancelamento');
            $who = $byCustomer ? 'Cancelado pelo cliente' : 'Cancelado pela profissional';
            $this->transition($booking, BookingStatus::Cancelled, $actorId, $this->join($who, $reason, $note), byCustomer: $byCustomer);
        });
    }

    /**
     * Quanto fica retido e quanto volta em crédito se cancelar agora.
     *
     * @return array{late: bool, retention_percent: int, covered_minutes: int, retained_minutes: int, refunded_minutes: int}
     */
    public function cancellationPreview(Booking $booking, bool $byCustomer): array
    {
        $settings = SchedulingSettings::for($this->tenant());
        $hoursLeft = CarbonImmutable::now()->diffInMinutes($booking->starts_at, false) / 60;
        $late = $hoursLeft < $settings->cancelMinHours();

        $percent = ($byCustomer && $late && $booking->status !== BookingStatus::ReschedulingPending)
            ? $settings->retentionPercent()
            : 0;

        $covered = $booking->coveredMinutes();
        $retained = $this->retained($booking, $percent);

        return [
            'late' => $late,
            'retention_percent' => $percent,
            'covered_minutes' => $covered,
            'retained_minutes' => $retained,
            'refunded_minutes' => $covered - $retained,
        ];
    }

    public function markPaid(Booking $booking, ?int $actorId = null): void
    {
        DB::transaction(function () use ($booking, $actorId): void {
            // Relê com trava: o pagamento não pode correr junto com a
            // expiração (o horário expiraria com o dinheiro já recebido).
            $this->relock($booking);

            if ($booking->status->isFinal()) {
                throw new SchedulingException('Este agendamento já foi encerrado.');
            }

            $booking->payment_status = PaymentStatus::Paid;
            $booking->paid_cents = $booking->price_cents;
            $booking->payment_due_at = null;

            if ($booking->status === BookingStatus::PendingPayment) {
                $next = SchedulingSettings::for($this->tenant())->autoConfirm() ? BookingStatus::Confirmed : BookingStatus::Pending;
                $this->transition($booking, $next, $actorId, 'Pagamento registrado');

                return;
            }

            $booking->save();
            $this->log($booking, $booking->status, $booking->status, $actorId, 'Pagamento registrado');
        });
    }

    /**
     * Parte do valor paga antes (sinal). O restante fica para o
     * atendimento ou para um novo pagamento online.
     */
    public function registerPartialPayment(Booking $booking, int $amountCents, ?int $actorId = null): void
    {
        DB::transaction(function () use ($booking, $amountCents, $actorId): void {
            // Dois sinais ao mesmo tempo não podem perder um dos valores.
            $this->relock($booking);

            if ($booking->status->isFinal()) {
                throw new SchedulingException('Este agendamento já foi encerrado.');
            }

            if ($booking->paid_cents + $amountCents >= $booking->price_cents) {
                $this->markPaid($booking, $actorId);

                return;
            }

            $booking->paid_cents += $amountCents;
            $booking->save();

            $note = 'Sinal de R$ '.number_format($amountCents / 100, 2, ',', '.').' recebido';

            if ($booking->status === BookingStatus::PendingPayment) {
                $next = SchedulingSettings::for($this->tenant())->autoConfirm() ? BookingStatus::Confirmed : BookingStatus::Pending;
                $booking->payment_due_at = null;
                $this->transition($booking, $next, $actorId, $note);

                return;
            }

            $this->log($booking, $booking->status, $booking->status, $actorId, $note);
        });
    }

    public function complete(Booking $booking, ?int $actorId = null): void
    {
        $this->assertStarted($booking);

        DB::transaction(function () use ($booking, $actorId): void {
            $this->wallet->settleReservation($booking, $booking->credit_minutes_used, 'Atendimento concluído', $actorId);
            $this->transition($booking, BookingStatus::Completed, $actorId, 'Atendimento concluído');
        });
    }

    public function noShow(Booking $booking, ?int $actorId = null): void
    {
        $this->assertStarted($booking);
        $percent = SchedulingSettings::for($this->tenant())->retentionPercent();

        DB::transaction(function () use ($booking, $actorId, $percent): void {
            $note = $this->settle($booking, $percent, 'Não compareceu');
            $this->transition($booking, BookingStatus::NoShow, $actorId, $this->join('Não compareceu', null, $note));
        });
    }

    /** A profissional propõe outro horário; o cliente aceita pelo link. */
    public function propose(Booking $booking, CarbonInterface $newStart, ?int $actorId = null): void
    {
        $start = CarbonImmutable::instance($newStart)->utc()->startOfMinute();
        $end = $start->addMinutes($booking->durationMinutes());

        DB::transaction(function () use ($booking, $start, $end, $actorId): void {
            $this->lockAgenda($this->tenant());
            $this->assertSlot($this->tenant(), $booking->service, $start, $end, true, $booking->id);

            $booking->proposed_starts_at = $start;
            $this->transition($booking, BookingStatus::ReschedulingPending, $actorId, 'Novo horário proposto', from: [BookingStatus::Pending, BookingStatus::Confirmed]);
        });
    }

    public function acceptProposal(Booking $booking): void
    {
        if ($booking->status !== BookingStatus::ReschedulingPending || $booking->proposed_starts_at === null) {
            throw new SchedulingException('Não há proposta de horário para aceitar.');
        }

        $start = CarbonImmutable::instance($booking->proposed_starts_at)->utc();
        $end = $start->addMinutes($booking->durationMinutes());

        DB::transaction(function () use ($booking, $start, $end): void {
            $this->lockAgenda($this->tenant());

            if ((new Availability($this->tenant()))->hasConflict($start, $end, $booking->id)) {
                throw new SchedulingException('O horário proposto não está mais livre. Fale com a profissional.');
            }

            $booking->starts_at = $start;
            $booking->ends_at = $end;
            // Horário novo, lembrete novo.
            $booking->reminder_sent_at = null;
            $booking->proposed_starts_at = null;
            $booking->confirmed_by_client_at = CarbonImmutable::now()->utc();
            $this->transition($booking, BookingStatus::Confirmed, null, 'Cliente aceitou o novo horário');
        });
    }

    /**
     * Encerramento de vídeo chamada (VideoSessions): consome da reserva o
     * que a sessão cobrou, devolve o resto e fecha o agendamento.
     */
    public function finishVideo(Booking $booking, BookingStatus $to, int $consumeMinutes, string $note): void
    {
        DB::transaction(function () use ($booking, $to, $consumeMinutes, $note): void {
            $this->wallet->settleReservation($booking, $consumeMinutes, 'Vídeo chamada: '.$note);

            if ($booking->status !== $to) {
                $this->transition($booking, $to, null, sprintf('%s · %d min cobrados', $note, $consumeMinutes));
            }
        });
    }

    /**
     * O cliente confirma presença pelo link do lembrete. Idempotente.
     */
    public function confirmAttendance(Booking $booking): void
    {
        if ($booking->status !== BookingStatus::Confirmed || $booking->starts_at->isPast()) {
            throw new SchedulingException('Este agendamento não está aguardando confirmação de presença.');
        }

        if ($booking->confirmed_by_client_at !== null) {
            return;
        }

        DB::transaction(function () use ($booking): void {
            $booking->confirmed_by_client_at = CarbonImmutable::now()->utc();
            $booking->save();
            $this->log($booking, $booking->status, $booking->status, null, 'Presença confirmada pelo cliente');

            DB::afterCommit(fn () => app(BookingNotifier::class)->clientConfirmed($booking));
        });
    }

    /**
     * Remarcação direta. Pelo cliente, respeita a política (permitida,
     * limite por agendamento, antecedência mínima). O valor pago e o
     * crédito reservado continuam no agendamento.
     */
    public function reschedule(Booking $booking, CarbonInterface $newStart, ?int $actorId, bool $byCustomer, bool $allowOutsideHours = false): void
    {
        if (! in_array($booking->status, [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::PendingPayment], true)) {
            throw new SchedulingException('Este agendamento não pode ser remarcado no estado atual.');
        }

        $settings = SchedulingSettings::for($this->tenant());

        if ($byCustomer) {
            if (! $settings->allowReschedule()) {
                throw new SchedulingException('A remarcação não está disponível. Fale com a profissional.');
            }

            if ($booking->reschedule_count >= $settings->rescheduleLimit()) {
                throw new SchedulingException('O limite de remarcações deste agendamento foi atingido.');
            }

            if ($this->cancellationPreview($booking, true)['late']) {
                throw new SchedulingException(sprintf('A remarcação precisa ser feita com pelo menos %d horas de antecedência.', $settings->cancelMinHours()));
            }
        }

        $start = CarbonImmutable::instance($newStart)->utc()->startOfMinute();
        $end = $start->addMinutes($booking->durationMinutes());
        $old = $booking->starts_at->copy();

        DB::transaction(function () use ($booking, $start, $end, $actorId, $byCustomer, $allowOutsideHours, $old): void {
            $this->lockAgenda($this->tenant());
            $this->assertSlot($this->tenant(), $booking->service, $start, $end, ! $byCustomer && $allowOutsideHours, $booking->id);

            $booking->starts_at = $start;
            $booking->ends_at = $end;
            // Horário novo, lembrete novo.
            $booking->reminder_sent_at = null;

            if ($byCustomer) {
                $booking->reschedule_count++;
            }

            $booking->save();

            DB::afterCommit(fn () => app(BookingNotifier::class)->rescheduled($booking));
            DB::afterCommit(fn () => app(VideoSessions::class)->syncWithBooking($booking));
            // O horário antigo ficou livre.
            DB::afterCommit(fn () => app(Waitlist::class)->slotFreed($booking->service, $old));

            $tz = $this->tenant()->timezone;
            $this->log($booking, $booking->status, $booking->status, $actorId, sprintf(
                'Remarcado de %s para %s',
                $old->setTimezone($tz)->format('d/m H:i'),
                $start->setTimezone($tz)->format('d/m H:i'),
            ));
        });
    }

    /** Agendamentos com prazo de pagamento vencido liberam o horário. */
    public function expireUnpaid(): int
    {
        $count = 0;

        Booking::query()
            ->with(['customer', 'service'])
            ->where('status', BookingStatus::PendingPayment)
            ->where('payment_due_at', '<=', CarbonImmutable::now()->utc())
            ->get()
            ->each(function (Booking $booking) use (&$count): void {
                $expired = DB::transaction(function () use ($booking): bool {
                    // Relê com trava: um pagamento pode ter chegado agora.
                    $this->relock($booking);

                    if ($booking->status !== BookingStatus::PendingPayment
                        || $booking->payment_due_at === null
                        || $booking->payment_due_at->isFuture()) {
                        return false;
                    }

                    $note = $this->settle($booking, 0, 'Prazo de pagamento vencido');
                    $this->transition($booking, BookingStatus::Expired, null, $this->join('Prazo de pagamento vencido', null, $note));

                    return true;
                });
                $count += $expired ? 1 : 0;
            });

        return $count;
    }

    /** Pendentes sem aprovação depois de X horas são liberados (0 = desligado). */
    public function releaseStalePending(): int
    {
        $hours = SchedulingSettings::for($this->tenant())->pendingAutoReleaseHours();

        if ($hours === 0) {
            return 0;
        }

        $count = 0;

        Booking::query()
            ->with(['customer', 'service'])
            ->where('status', BookingStatus::Pending)
            ->where('created_at', '<=', CarbonImmutable::now()->utc()->subHours($hours))
            ->get()
            ->each(function (Booking $booking) use (&$count): void {
                DB::transaction(function () use ($booking): void {
                    $note = $this->settle($booking, 0, 'Sem aprovação no prazo');
                    $this->transition($booking, BookingStatus::Cancelled, null, $this->join('Liberado: sem aprovação no prazo', null, $note));
                });
                $count++;
            });

        return $count;
    }

    /**
     * Aplica a retenção e devolve o resto em crédito.
     * Crédito usado: volta aos lotes de origem. Valor pago em dinheiro:
     * vira um lote novo de reembolso, com a validade da política.
     *
     * @return string|null resumo para o histórico
     */
    private function settle(Booking $booking, int $retentionPercent, string $reason): ?string
    {
        $creditMinutes = $booking->credit_minutes_used;
        $moneyMinutes = $booking->coveredMinutes() - $creditMinutes;

        $retainedCredit = (int) round($creditMinutes * $retentionPercent / 100);
        $retainedMoney = (int) round($moneyMinutes * $retentionPercent / 100);

        if ($creditMinutes > 0) {
            $this->wallet->settleReservation($booking, $retainedCredit, $reason);
        }

        $refundMoney = $moneyMinutes - $retainedMoney;

        if ($refundMoney > 0) {
            $days = SchedulingSettings::for($this->tenant())->refundCreditValidityDays();

            $this->wallet->grant(
                customer: $booking->customer,
                minutes: $refundMoney,
                expiresAt: $days > 0 ? CarbonImmutable::now()->addDays($days) : null,
                sourceType: 'booking_refund',
                type: WalletEntryType::Refund,
                note: $reason.' do agendamento #'.$booking->id,
                sourceId: $booking->id,
                bookingId: $booking->id,
            );
        }

        $covered = $creditMinutes + $moneyMinutes;

        if ($covered === 0) {
            return null;
        }

        $retained = $retainedCredit + $retainedMoney;

        return $retained > 0
            ? sprintf('Retenção de %d%%: %d min retidos, %d min devolvidos em crédito', $retentionPercent, $retained, $covered - $retained)
            : sprintf('%d min devolvidos em crédito', $covered);
    }

    private function retained(Booking $booking, int $percent): int
    {
        $credit = $booking->credit_minutes_used;
        $money = $booking->coveredMinutes() - $credit;

        return (int) round($credit * $percent / 100) + (int) round($money * $percent / 100);
    }

    /** @param  list<BookingStatus>|null  $from  estados de origem aceitos, além da tabela do enum */
    private function transition(Booking $booking, BookingStatus $to, ?int $actorId, ?string $note, ?array $from = null, bool $byCustomer = false): void
    {
        $current = $booking->status;

        if (($from !== null && ! in_array($current, $from, true)) || ! $current->canTransitionTo($to)) {
            throw new SchedulingException(sprintf(
                'Não é possível passar de "%s" para "%s".',
                $current->label(),
                $to->label(),
            ));
        }

        $booking->status = $to;
        $booking->save();

        $this->log($booking, $current, $to, $actorId, $note);

        // Encerrado sem atendimento: cancela o pedido aberto e apaga a
        // cobrança no Asaas. Depois do commit, para a chamada externa não
        // segurar a trava da agenda nem rodar se a transação desfizer.
        if ($to->isFinal() && $to !== BookingStatus::Completed) {
            DB::afterCommit(fn () => app(Checkout::class)->cancelForBooking($booking));
        }

        if ($to === BookingStatus::Completed) {
            // Falha no selo não pode desfazer o "concluído": registra e segue.
            DB::afterCommit(fn () => rescue(fn () => app(Loyalty::class)->stamp($booking)));
        }

        if ($to->isFinal()) {
            DB::afterCommit(fn () => rescue(fn () => app(SafetyCheckIns::class)->bookingClosed($this->current->getOrFail(), $booking)));
        }

        DB::afterCommit(fn () => app(BookingNotifier::class)->changed($booking, $current, $to, $byCustomer));
        DB::afterCommit(fn () => app(VideoSessions::class)->syncWithBooking($booking));

        // Horário que voltou a ficar livre: avisa a lista de espera.
        if (in_array($to, [BookingStatus::Cancelled, BookingStatus::Expired, BookingStatus::Rejected], true) && $current->occupiesSlot()) {
            DB::afterCommit(fn () => app(Waitlist::class)->slotFreed($booking->service, $booking->starts_at));
        }
    }

    private function log(Booking $booking, ?BookingStatus $from, BookingStatus $to, ?int $actorId, ?string $note): void
    {
        BookingStatusHistory::query()->create([
            'booking_id' => $booking->id,
            'from' => $from?->value,
            'to' => $to->value,
            'actor_id' => $actorId,
            'note' => $note === null ? null : mb_substr($note, 0, 255),
        ]);
    }

    /**
     * Valida o horário dentro da transação, já com a agenda travada.
     */
    private function assertSlot(Tenant $tenant, Service $service, CarbonImmutable $start, CarbonImmutable $end, bool $allowOutsideHours, ?int $ignoreBookingId = null): void
    {
        $availability = new Availability($tenant);

        if ($allowOutsideHours) {
            if ($availability->hasConflict($start, $end, $ignoreBookingId)) {
                throw new SchedulingException('Já existe um agendamento nesse horário.');
            }

            return;
        }

        if (! $availability->isAvailable($service, $start, $ignoreBookingId)) {
            throw new SchedulingException('Esse horário não está mais disponível. Escolha outro.');
        }
    }

    private function assertStarted(Booking $booking): void
    {
        if ($booking->starts_at->isFuture()) {
            throw new SchedulingException('O atendimento ainda não começou.');
        }
    }

    /**
     * Trava a agenda da profissional até o fim da transação. Dois clientes
     * tentando o mesmo horário ficam em fila; o segundo vê o conflito.
     * (No SQLite dos testes o lock é ignorado; a transação já serializa.)
     */
    /** Trava a linha do agendamento e recarrega o estado atual dela. */
    private function relock(Booking $booking): void
    {
        Booking::query()->whereKey($booking->id)->lockForUpdate()->first();
        $booking->refresh();
    }

    private function lockAgenda(Tenant $tenant): void
    {
        Tenant::query()->whereKey($tenant->id)->lockForUpdate()->first();
    }

    private function tenant(): Tenant
    {
        return $this->current->getOrFail();
    }

    private function join(string $base, ?string $reason, ?string $note): string
    {
        return implode('. ', array_filter([$base, $reason, $note], fn (?string $s): bool => $s !== null && $s !== ''));
    }
}
