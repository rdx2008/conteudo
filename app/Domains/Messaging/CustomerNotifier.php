<?php

namespace App\Domains\Messaging;

use App\Domains\Monetization\CustomerAuth;
use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\Order;
use App\Models\VipSubscription;
use App\Support\Money;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Mensagens de vendas e de acesso ao cliente (escopo T10, T11 e C1),
 * pelo WhatsApp da profissional ou por e-mail. Nunca lança.
 */
final class CustomerNotifier
{
    /** Link de acesso que vai junto com a confirmação de compra. */
    public const PURCHASE_LINK_TTL_MINUTES = 60 * 24 * 3;

    public function __construct(
        private readonly Messenger $messenger,
        private readonly WhatsAppInstances $instances,
        private readonly CurrentTenant $current,
        private readonly CustomerAuth $auth,
    ) {}

    public function purchaseConfirmed(Order $order): void
    {
        $this->safely(function () use ($order): void {
            if ($this->messenger->alreadySent($order, 'purchase.confirmed.customer', 'customer')) {
                return;
            }

            $order->loadMissing(['customer', 'items']);
            $link = $this->auth->loginUrl($order->customer, '/conta', self::PURCHASE_LINK_TTL_MINUTES);

            $this->send($order->customer, 'purchase.confirmed.customer', [
                'produto' => $order->items->pluck('description')->implode(', '),
                'valor' => Money::brl($order->total_cents),
            ], $link, $order);
        });
    }

    public function vipExpiring(VipSubscription $subscription): void
    {
        $this->safely(function () use ($subscription): void {
            $subscription->loadMissing(['customer', 'plan']);
            $tenant = $this->current->getOrFail();

            $this->send($subscription->customer, 'vip.expiring.customer', [
                'plano' => $subscription->plan->name,
                'data' => $subscription->expires_at->copy()->setTimezone($tenant->timezone)->format('d/m/Y'),
            ], $tenant->url('/vip'));
        });
    }

    /** Devolve se saiu por algum canal (para a tela dizer onde procurar). */
    public function loginLink(Customer $customer): bool
    {
        $sent = false;

        $this->safely(function () use ($customer, &$sent): void {
            $log = $this->send($customer, 'customer.login', [], $this->auth->loginUrl($customer));
            $sent = $log !== null && $log->status->value !== 'skipped';
        });

        return $sent;
    }

    /** @param  array<string, string>  $vars */
    private function send(Customer $customer, string $event, array $vars, string $link, ?Model $subject = null): ?MessageLog
    {
        $tenant = $this->current->getOrFail();

        // Link de acesso sai sempre; avisos respeitam a preferência da profissional.
        if ($event !== 'customer.login' && ! MessagingSettings::for($tenant)->notifyCustomer()) {
            return null;
        }

        $vars = [
            'cliente' => $customer->name,
            'profissional' => $tenant->name,
            'link' => $link,
            ...$vars,
        ];

        return $this->messenger->deliver(new Outgoing(
            event: $event,
            audience: 'customer',
            body: Templates::render(Templates::body($event), $vars),
            subjectLine: Templates::render(Templates::subject($event), $vars).' · '.$tenant->name,
            tenantId: $tenant->id,
            phone: $customer->whatsappPhone(),
            email: $customer->email,
            instance: $this->instances->sendingInstance($tenant),
            actionUrl: $link,
            subject: $subject,
        ));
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
