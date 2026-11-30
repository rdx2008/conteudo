<?php

namespace App\Domains\Privacy;

use App\Domains\Platform\Audit;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\MessageLog;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\VaultFavorite;
use App\Models\VaultGrant;
use App\Models\VideoSession;
use App\Models\VipSubscription;
use App\Models\WalletEntry;
use App\Support\Phone;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * LGPD da cliente final: exportar os dados e excluir a ficha.
 *
 * Exclusão vira anonimização quando existe agendamento ou pedido: esses
 * registros financeiros ficam pelo prazo legal, só que sem nome, contato
 * nem observações. Sem nada financeiro, a ficha é apagada de vez.
 */
final class CustomerPrivacy
{
    public const ANONYMOUS_NAME = 'Cliente removida';

    public function __construct(private readonly Audit $audit) {}

    /**
     * Tudo o que a profissional guarda sobre a cliente, em formato legível.
     *
     * @return array<string, mixed>
     */
    public function export(Customer $customer, string $requestedBy): array
    {
        $tenant = Tenant::query()->findOrFail($customer->tenant_id);
        $tz = $tenant->timezone;
        $at = fn (?\DateTimeInterface $d): ?string => $d === null ? null : CarbonImmutable::instance($d)->setTimezone($tz)->format('Y-m-d H:i');

        $data = [
            'gerado_em' => CarbonImmutable::now($tz)->format('Y-m-d H:i'),
            'profissional' => $tenant->name,
            'cadastro' => [
                'nome' => $customer->name,
                'email' => $customer->email,
                'telefone' => $customer->phone,
                'documento' => $customer->document,
                'data_nascimento' => $customer->birthdate?->format('Y-m-d'),
                'observacoes_da_profissional' => $customer->notes,
                'bloqueada' => $customer->is_blocked,
                'criada_em' => $at($customer->created_at),
                'whatsapp' => [
                    'aceite_em' => $at($customer->whatsapp_consent_at),
                    'origem_do_aceite' => $customer->whatsapp_consent_source,
                    'recusa_em' => $at($customer->whatsapp_opt_out_at),
                ],
            ],
            'agendamentos' => Booking::query()->with('service')->where('customer_id', $customer->id)->orderBy('starts_at')->get()
                ->map(fn (Booking $b): array => [
                    'inicio' => $at($b->starts_at),
                    'servico' => $b->service->name,
                    'status' => $b->status->label(),
                    'valor' => $b->price_cents / 100,
                    'pago' => $b->paid_cents / 100,
                    'observacoes' => $b->notes,
                ])->all(),
            'creditos' => WalletEntry::query()->where('customer_id', $customer->id)->orderBy('id')->get()
                ->map(fn (WalletEntry $e): array => [
                    'data' => $at($e->created_at),
                    'tipo' => $e->type->label(),
                    'minutos' => $e->minutes,
                    'nota' => $e->note,
                ])->all(),
            'pacotes' => CustomerPackage::query()->with('package')->where('customer_id', $customer->id)->get()
                ->map(fn (CustomerPackage $p): array => [
                    'pacote' => $p->package->name,
                    'creditos' => $p->credits,
                    'validade' => $at($p->expires_at),
                ])->all(),
            'vip' => VipSubscription::query()->with('plan')->where('customer_id', $customer->id)->get()
                ->map(fn (VipSubscription $v): array => [
                    'plano' => $v->plan->name,
                    'status' => $v->status->label(),
                    'inicio' => $at($v->started_at),
                    'fim' => $at($v->expires_at),
                ])->all(),
            'pedidos' => Order::query()->with('items')->where('customer_id', $customer->id)->orderBy('id')->get()
                ->map(fn (Order $o): array => [
                    'numero' => $o->number,
                    'status' => $o->status->label(),
                    'total' => $o->total_cents / 100,
                    'pago_em' => $at($o->paid_at),
                    'itens' => $o->items->pluck('description')->all(),
                ])->all(),
            'packs_liberados' => VaultGrant::query()->with('item')->where('customer_id', $customer->id)->get()
                ->map(fn (VaultGrant $g): array => ['pack' => $g->item->title, 'liberado_em' => $at($g->created_at)])->all(),
            'video_chamadas' => VideoSession::query()->where('customer_id', $customer->id)->get()
                ->map(fn (VideoSession $s): array => [
                    'inicio' => $at($s->scheduled_start),
                    'status' => $s->status->label(),
                    'minutos_usados' => $s->minutes_consumed,
                ])->all(),
            'mensagens_enviadas' => $this->messages($customer)->latest('id')->limit(500)->get()
                ->map(fn (MessageLog $m): array => [
                    'data' => $at($m->created_at),
                    'canal' => $m->channel->value,
                    'assunto' => $m->event,
                    'status' => $m->status->value,
                ])->all(),
        ];

        $this->audit->record('customer.exported', $customer, after: ['por' => $requestedBy]);

        return $data;
    }

    /**
     * Exclui ou anonimiza. Devolve "deleted" ou "anonymized".
     */
    public function erase(Customer $customer, string $requestedBy, bool $audit = true): string
    {
        $hasFinancial = Booking::query()->where('customer_id', $customer->id)->exists()
            || Order::query()->where('customer_id', $customer->id)->exists();

        $before = ['nome' => $customer->name, 'email' => $customer->email];

        DB::transaction(function () use ($customer, $hasFinancial): void {
            $this->messages($customer)->update(['recipient' => '[removido]', 'body' => '[removido]', 'fallback_email' => null]);
            VaultFavorite::query()->where('customer_id', $customer->id)->delete();

            if (! $hasFinancial) {
                $customer->delete(); // carteira, pacotes, VIP e packs saem em cascata

                return;
            }

            Booking::query()->where('customer_id', $customer->id)->update(['notes' => null]);

            $customer->forceFill([
                'user_id' => null,
                'name' => self::ANONYMOUS_NAME,
                'email' => null,
                'phone' => null,
                'document' => null,
                'notes' => null,
                'birthdate' => null,
                'is_blocked' => true,
                'block_reason' => 'Dados removidos a pedido (LGPD)',
                'whatsapp_opt_out_at' => now(),
                'anonymized_at' => now(),
            ])->save();
        });

        $result = $hasFinancial ? 'anonymized' : 'deleted';

        if (! $audit) {
            return $result;
        }

        $this->audit->record('customer.erased', $customer, $before, ['resultado' => $result, 'por' => $requestedBy]);

        return $result;
    }

    /** Liga ou desliga os avisos por WhatsApp a pedido da cliente. */
    public function setWhatsApp(Customer $customer, bool $accept): void
    {
        $customer->forceFill($accept
            ? ['whatsapp_opt_out_at' => null, 'whatsapp_consent_at' => now(), 'whatsapp_consent_source' => 'area_do_cliente']
            : ['whatsapp_opt_out_at' => now()])->save();

        $this->audit->record($accept ? 'customer.whatsapp_opt_in' : 'customer.whatsapp_opt_out', $customer);
    }

    /** @return Builder<MessageLog> */
    private function messages(Customer $customer)
    {
        $recipients = array_values(array_filter([$customer->email, $customer->phone, Phone::whatsapp($customer->phone)]));

        return MessageLog::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $customer->tenant_id)
            ->where('audience', 'customer')
            ->whereIn('recipient', $recipients === [] ? ['—'] : $recipients);
    }
}
