<?php

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\WaitlistEntry;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lista de espera da agenda (Fase 11): quem pediu aviso de horário livre.
 */
final class WaitlistController extends Controller
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function index(): Response
    {
        $tenant = $this->current->getOrFail();
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay()->toDateString();

        $entries = WaitlistEntry::query()
            ->with(['customer', 'service'])
            ->whereDate('day', '>=', $today)
            ->orderBy('day')
            ->orderBy('id')
            ->get();

        return Inertia::render('Painel/Waitlist/Index', [
            'entries' => $entries->map(fn (WaitlistEntry $e): array => [
                'id' => $e->id,
                'customer' => $e->customer->name,
                'phone' => $e->customer->phone,
                'service' => $e->service->name,
                'day' => $e->day->format('d/m/Y'),
                'weekday' => $e->day->translatedFormat('D'),
                'notified' => $e->status === WaitlistEntry::NOTIFIED,
                'notifiedAt' => $e->notified_at?->timezone($tenant->timezone)->format('d/m H:i'),
            ])->all(),
        ]);
    }

    public function destroy(WaitlistEntry $entry): RedirectResponse
    {
        $entry->delete();

        return back()->with('success', 'Removida da lista de espera.');
    }
}
