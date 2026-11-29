<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Video\Jitsi;
use App\Domains\Video\VideoPackSales;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\VideoPack;
use App\Models\VideoPackSale;
use App\Models\VideoSession;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Vídeo chamada no painel (escopo T12): pacotes de minutos, próximas
 * sessões com acesso à sala e histórico de cobrança.
 */
final class VideoController extends Controller
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function index(Jitsi $jitsi): Response
    {
        $tz = $this->current->getOrFail()->timezone;
        $now = CarbonImmutable::now()->utc();

        $present = fn (VideoSession $s): array => [
            'id' => $s->id,
            'customer' => $s->customer->name,
            'customerId' => $s->customer_id,
            'service' => $s->booking->service->name,
            'when' => $s->scheduled_start->copy()->setTimezone($tz)->translatedFormat('D, d/m H:i'),
            'duration' => $s->scheduled_duration,
            'status' => $s->status->value,
            'statusLabel' => $s->status->label(),
            'tone' => $s->status->tone(),
            'bookingStatus' => $s->booking->status->label(),
            'consumed' => $s->minutes_consumed,
            'refunded' => $s->minutes_refunded,
            'roomUrl' => route('room.show', $s),
        ];

        return Inertia::render('Painel/Video/Index', [
            'configured' => $jitsi->configured(),
            'packs' => VideoPack::query()->orderByDesc('is_active')->orderBy('minutes')->get()->map(fn (VideoPack $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'minutes' => $p->minutes,
                'priceCents' => $p->price_cents,
                'validityDays' => $p->validity_days,
                'isActive' => $p->is_active,
            ])->all(),
            'upcoming' => VideoSession::query()
                ->with(['customer', 'booking.service'])
                ->whereIn('status', ['scheduled', 'started'])
                ->where('scheduled_start', '>=', $now->subHours(2))
                ->orderBy('scheduled_start')
                ->limit(30)
                ->get()
                ->map($present)
                ->all(),
            'recent' => VideoSession::query()
                ->with(['customer', 'booking.service'])
                ->whereNotIn('status', ['scheduled', 'started'])
                ->latest('ended_at')
                ->limit(30)
                ->get()
                ->map($present)
                ->all(),
            'sales' => VideoPackSale::query()->with(['pack', 'customer'])->latest('id')->limit(15)->get()->map(fn (VideoPackSale $s): array => [
                'id' => $s->id,
                'customer' => $s->customer->name,
                'pack' => $s->pack->name,
                'minutes' => $s->minutes,
                'origin' => $s->order_id !== null ? 'Compra' : 'Concedido',
                'at' => $s->created_at?->copy()->setTimezone($tz)->format('d/m/Y H:i'),
            ])->all(),
            'customers' => Customer::query()->orderBy('name')->limit(500)->get(['id', 'name', 'email']),
            'shopUrl' => $this->current->getOrFail()->url('/video'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        VideoPack::query()->create($this->validated($request));

        return back()->with('success', 'Pacote de minutos criado.');
    }

    public function update(Request $request, VideoPack $pack): RedirectResponse
    {
        $pack->update($this->validated($request));

        return back()->with('success', 'Pacote de minutos salvo.');
    }

    public function destroy(VideoPack $pack): RedirectResponse
    {
        if (VideoPackSale::query()->where('video_pack_id', $pack->id)->exists()) {
            return back()->with('error', 'Este pacote já foi vendido. Desative em vez de excluir.');
        }

        $pack->delete();

        return back()->with('success', 'Pacote de minutos excluído.');
    }

    public function grant(Request $request, VideoPackSales $sales): RedirectResponse
    {
        $tenantId = $this->current->getOrFail()->id;

        $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('tenant_customers', 'id')->where('tenant_id', $tenantId)],
            'video_pack_id' => ['required', 'integer', Rule::exists('video_packs', 'id')->where('tenant_id', $tenantId)],
        ], [], ['customer_id' => 'cliente', 'video_pack_id' => 'pacote']);

        $customer = Customer::query()->findOrFail($request->integer('customer_id'));
        $pack = VideoPack::query()->findOrFail($request->integer('video_pack_id'));

        $sales->grant($customer, $pack, actorId: $request->user()?->id);

        return back()->with('success', sprintf('%d minutos concedidos a %s.', $pack->minutes, $customer->name));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'minutes' => ['required', 'integer', 'min:15', 'max:6000'],
            'price' => ['required', 'numeric', 'min:1', 'max:100000'],
            'validity_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'is_active' => ['boolean'],
        ], [], ['minutes' => 'minutos', 'price' => 'preço', 'validity_days' => 'validade']);

        return [
            'name' => $data['name'],
            'minutes' => (int) $data['minutes'],
            'price_cents' => (int) round(((float) $data['price']) * 100),
            'validity_days' => (int) $data['validity_days'],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
