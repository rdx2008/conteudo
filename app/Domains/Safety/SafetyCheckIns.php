<?php

namespace App\Domains\Safety;

use App\Domains\Messaging\Messenger;
use App\Domains\Messaging\Outgoing;
use App\Domains\Messaging\Templates;
use App\Domains\Messaging\WhatsAppInstances;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\SafetyCheck;
use App\Models\Tenant;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Throwable;

/**
 * Contato de confiança (segurança da profissional).
 *
 * Quando um atendimento confirmado começa, o contato escolhido por ela
 * recebe o horário e o primeiro nome do cliente, e ela recebe um link
 * sem login com "Terminei, está tudo bem" e "Preciso de ajuda". Se não
 * confirmar até o fim do atendimento + a folga escolhida, o contato
 * recebe um alerta. Tudo pelo WhatsApp da agência: não depende do dela.
 */
final class SafetyCheckIns
{
    /** O link do atendimento vale por este tempo depois do início. */
    public const LINK_HOURS = 12;

    /** Atendimento que começou há mais que isto (servidor fora do ar) não abre acompanhamento. */
    private const START_WINDOW_MINUTES = 30;

    public function __construct(private readonly Messenger $messenger) {}

    /** Uma passada da rotina (a cada minuto) para a profissional atual. */
    public function tick(Tenant $tenant): int
    {
        $settings = SafetySettings::for($tenant);
        $now = CarbonImmutable::now();
        $done = 0;

        if ($settings->active()) {
            Booking::query()
                ->with(['customer', 'service'])
                ->where('status', BookingStatus::Confirmed)
                ->whereBetween('starts_at', [$now->subMinutes(self::START_WINDOW_MINUTES), $now])
                ->whereNotIn('id', SafetyCheck::query()->select('booking_id'))
                ->orderBy('starts_at')
                ->each(function (Booking $booking) use ($tenant, $settings, &$done): void {
                    $this->start($tenant, $settings, $booking);
                    $done++;
                });
        }

        SafetyCheck::query()
            ->with(['booking.customer', 'booking.service'])
            ->whereNull('ok_at')
            ->whereNull('alerted_at')
            // Depois do "Preciso de ajuda" o contato já foi avisado: sem
            // lembrete nem segundo alerta de "não confirmou".
            ->whereNull('help_at')
            ->orderBy('due_at')
            ->each(function (SafetyCheck $check) use ($tenant, $settings, $now, &$done): void {
                if ($check->due_at->lte($now)) {
                    $this->alert($tenant, $settings, $check);
                    $done++;
                } elseif ($check->reminded_at === null && $check->booking->ends_at->lte($now)) {
                    $check->forceFill(['reminded_at' => $now])->save();
                    $this->toProfessional($tenant, $settings, $check, 'safety.reminder.professional');
                    $done++;
                }
            });

        return $done;
    }

    public function start(Tenant $tenant, SafetySettings $settings, Booking $booking): SafetyCheck
    {
        $check = SafetyCheck::query()->create([
            'booking_id' => $booking->id,
            'token' => Str::random(48),
            'started_at' => CarbonImmutable::now(),
            'due_at' => CarbonImmutable::instance($booking->ends_at)->addMinutes($settings->graceMinutes()),
        ]);
        $check->setRelation('booking', $booking);

        $this->toContact($tenant, $settings, $check, 'safety.started.contact');
        $this->toProfessional($tenant, $settings, $check, 'safety.link.professional');

        return $check;
    }

    /** "Terminei, está tudo bem". Também vale marcar o atendimento como concluído. */
    public function ok(Tenant $tenant, SafetyCheck $check): void
    {
        if ($check->ok_at !== null) {
            return;
        }

        $wasAlerted = $check->alerted_at !== null || $check->help_at !== null;
        $check->forceFill(['ok_at' => CarbonImmutable::now()])->save();

        // Depois de um alerta o contato precisa saber que passou; antes dele,
        // o aviso de "está bem" fecha o acompanhamento do mesmo jeito.
        $this->toContact($tenant, SafetySettings::for($tenant), $check, 'safety.ok.contact', force: $wasAlerted);
    }

    /** "Preciso de ajuda": alerta na hora. */
    public function help(Tenant $tenant, SafetyCheck $check): void
    {
        $check->forceFill(['help_at' => CarbonImmutable::now(), 'ok_at' => null])->save();
        $this->toContact($tenant, SafetySettings::for($tenant), $check, 'safety.help.contact', force: true);
    }

    /**
     * Atendimento encerrado no painel (concluído, não compareceu, cancelado):
     * ela está mexendo no painel, então está bem. Sem isso o contato
     * receberia um alerta falso no fim da folga.
     */
    public function bookingClosed(Tenant $tenant, Booking $booking): void
    {
        $check = SafetyCheck::query()->where('booking_id', $booking->id)->first();

        if ($check !== null && $check->ok_at === null && $check->help_at === null) {
            $check->setRelation('booking', $booking);
            $this->ok($tenant, $check);
        }
    }

    /** Acompanhamento em aberto agora (para o painel). */
    public function current(): ?SafetyCheck
    {
        return SafetyCheck::query()
            ->with(['booking.customer', 'booking.service'])
            ->whereNull('ok_at')
            ->where('started_at', '>=', CarbonImmutable::now()->subHours(self::LINK_HOURS))
            ->latest('started_at')
            ->first();
    }

    public function findByToken(string $token): ?SafetyCheck
    {
        return SafetyCheck::query()
            ->with(['booking.customer', 'booking.service'])
            ->where('token', $token)
            ->where('started_at', '>=', CarbonImmutable::now()->subHours(self::LINK_HOURS))
            ->first();
    }

    public static function url(Tenant $tenant, SafetyCheck $check): string
    {
        return $tenant->url('/seguranca/'.$check->token);
    }

    private function alert(Tenant $tenant, SafetySettings $settings, SafetyCheck $check): void
    {
        $check->forceFill(['alerted_at' => CarbonImmutable::now()])->save();
        $this->toContact($tenant, $settings, $check, 'safety.alert.contact', force: true);
    }

    private function toContact(Tenant $tenant, SafetySettings $settings, SafetyCheck $check, string $event, bool $force = false): void
    {
        // Contato removido no meio do caminho: só os alertas insistem no último salvo.
        if (! $force && ! $settings->active()) {
            return;
        }

        $this->send($tenant, $check, $event, 'contact', $settings->values['contact_phone'], $this->vars($tenant, $settings, $check));
    }

    private function toProfessional(Tenant $tenant, SafetySettings $settings, SafetyCheck $check, string $event): void
    {
        $this->send($tenant, $check, $event, 'professional', $tenant->whatsapp, $this->vars($tenant, $settings, $check));
    }

    /** @param  array<string, string>  $vars */
    private function send(Tenant $tenant, SafetyCheck $check, string $event, string $audience, ?string $phone, array $vars): void
    {
        try {
            $this->messenger->deliver(new Outgoing(
                event: $event,
                audience: $audience,
                body: Templates::render(Templates::body($event, false), $vars),
                subjectLine: Templates::render(Templates::subject($event), $vars),
                tenantId: $tenant->id,
                phone: $phone,
                email: $audience === 'professional' ? $tenant->loadMissing('owner')->owner?->email : null,
                instance: WhatsAppInstances::platformInstance(),
                actionUrl: $audience === 'professional' ? self::url($tenant, $check) : null,
                subject: $check->booking,
            ));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array<string, string> */
    private function vars(Tenant $tenant, SafetySettings $settings, SafetyCheck $check): array
    {
        $booking = $check->booking;
        $first = Str::of($booking->customer->name)->trim()->explode(' ')->first() ?: 'Cliente';
        $client = $settings->shareClientPhone() && $booking->customer->phone !== null
            ? sprintf('%s · %s', $first, Phone::format($booking->customer->phone))
            : $first;

        return [
            'contato' => $settings->contactName(),
            'profissional' => $tenant->name,
            'cliente' => $client,
            'inicio' => $this->time($booking->starts_at, $tenant),
            'fim' => $this->time($booking->ends_at, $tenant),
            'prazo' => $this->time($check->due_at, $tenant),
            'local' => $settings->place() !== '' ? '📍 '.$settings->place() : '',
            'link' => self::url($tenant, $check),
        ];
    }

    private function time(CarbonInterface $at, Tenant $tenant): string
    {
        return CarbonImmutable::instance($at)->setTimezone($tenant->timezone)->format('H:i');
    }
}
