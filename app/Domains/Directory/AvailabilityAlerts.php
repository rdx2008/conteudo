<?php

namespace App\Domains\Directory;

use App\Domains\Messaging\Messenger;
use App\Domains\Messaging\Outgoing;
use App\Domains\Messaging\Templates;
use App\Domains\Messaging\WhatsAppInstances;
use App\Models\DirectoryAlert;
use App\Models\DirectoryListing;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Me avise quando ela estiver disponível" (anúncios).
 *
 * O cliente deixa o WhatsApp no anúncio e recebe um link para confirmar
 * (ninguém cadastra o número de outra pessoa). Confirmado, ganha um aviso
 * quando ela liga "Disponível agora", no máximo um a cada 12 horas.
 * Tudo pelo WhatsApp da agência; a profissional não vê os números.
 */
final class AvailabilityAlerts
{
    /** Intervalo mínimo entre dois avisos do mesmo anúncio para o mesmo número. */
    public const COOLDOWN_HOURS = 12;

    /** Quantos anúncios um mesmo número pode acompanhar. */
    public const MAX_PER_PHONE = 20;

    /** Pedidos ainda não confirmados por número (todos os anúncios). */
    public const MAX_UNCONFIRMED_PER_PHONE = 3;

    /** Mensagens de confirmação por número a cada 24 h (todos os anúncios). */
    public const MAX_CONFIRMATIONS_PER_DAY = 3;

    public function __construct(private readonly Messenger $messenger) {}

    /**
     * @return 'sent'|'already'|'limit'|'invalid'
     */
    public function subscribe(DirectoryListing $listing, string $phone): string
    {
        $number = Phone::whatsapp($phone);

        if ($number === null) {
            return 'invalid';
        }

        $alert = DirectoryAlert::query()
            ->where('directory_listing_id', $listing->id)
            ->where('phone', $number)
            ->first();

        if ($alert?->confirmed_at !== null) {
            return 'already';
        }

        if ($alert === null) {
            $total = DirectoryAlert::query()->where('phone', $number)->count();
            $pending = DirectoryAlert::query()->where('phone', $number)->whereNull('confirmed_at')->count();

            if ($total >= self::MAX_PER_PHONE || $pending >= self::MAX_UNCONFIRMED_PER_PHONE) {
                return 'limit';
            }
        }

        // Pedido repetido: só reenvia a confirmação depois de 24 h (evita usar
        // o formulário para mandar mensagens a um número qualquer).
        if ($alert !== null && $alert->updated_at?->gt(CarbonImmutable::now()->subDay())) {
            return 'sent';
        }

        // Teto por número, somando todos os anúncios: protege quem recebe e
        // o WhatsApp da plataforma. Por número, não por IP.
        $key = 'directory-alert-confirm:'.$number;

        if (RateLimiter::tooManyAttempts($key, self::MAX_CONFIRMATIONS_PER_DAY)) {
            return 'sent';
        }

        RateLimiter::hit($key, 86400);

        $alert ??= new DirectoryAlert(['directory_listing_id' => $listing->id, 'phone' => $number, 'token' => Str::random(40)]);
        $alert->touch();
        $alert->save();

        $this->send($alert, $listing, 'directory.alert.confirm', [
            'anuncio' => $listing->title,
            'link' => route('directory.alerts.confirm', $alert->token),
        ]);

        return 'sent';
    }

    public function confirm(string $token): ?DirectoryAlert
    {
        $alert = DirectoryAlert::query()->with('listing')->where('token', $token)->first();

        if ($alert !== null && $alert->confirmed_at === null) {
            $alert->forceFill(['confirmed_at' => CarbonImmutable::now()])->save();
        }

        return $alert;
    }

    /**
     * Para os avisos deste anúncio, ou de todos os anúncios do mesmo número.
     */
    public function stop(string $token, bool $all = false): ?DirectoryAlert
    {
        $alert = DirectoryAlert::query()->with('listing')->where('token', $token)->first();

        if ($alert === null) {
            return null;
        }

        $all
            ? DirectoryAlert::query()->where('phone', $alert->phone)->delete()
            : $alert->delete();

        return $alert;
    }

    /** Ela ligou "Disponível agora": avisa quem confirmou. */
    public function notify(DirectoryListing $listing): int
    {
        if (! $listing->isAvailableNow()) {
            return 0;
        }

        $sent = 0;
        $cutoff = CarbonImmutable::now()->subHours(self::COOLDOWN_HOURS);

        DirectoryAlert::query()
            ->where('directory_listing_id', $listing->id)
            ->whereNotNull('confirmed_at')
            ->where(fn ($q) => $q->whereNull('last_sent_at')->orWhere('last_sent_at', '<', $cutoff))
            ->orderBy('id')
            ->each(function (DirectoryAlert $alert) use ($listing, &$sent): void {
                $alert->forceFill(['last_sent_at' => CarbonImmutable::now()])->save();
                $this->send($alert, $listing, 'directory.alert.available', [
                    'anuncio' => $listing->title,
                    'link' => route('directory.show', $listing->slug),
                    'saida' => route('directory.alerts.stop', $alert->token),
                ]);
                $sent++;
            });

        return $sent;
    }

    /** @param  array<string, string>  $vars */
    private function send(DirectoryAlert $alert, DirectoryListing $listing, string $event, array $vars): void
    {
        try {
            $this->messenger->deliver(new Outgoing(
                event: $event,
                audience: 'customer',
                body: Templates::render(Templates::body($event, false), $vars),
                subjectLine: Templates::render(Templates::subject($event), $vars),
                phone: $alert->phone,
                instance: WhatsAppInstances::platformInstance(),
                subject: $listing,
            ));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
