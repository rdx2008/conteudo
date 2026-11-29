<?php

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serviços da profissional (escopo T3). Preço chega em reais e é
 * gravado em centavos.
 */
final class ServiceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Painel/Services/Index', [
            'services' => Service::query()
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get()
                ->map(fn (Service $s): array => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'description' => $s->description,
                    'priceCents' => $s->price_cents,
                    'durationMinutes' => $s->duration_minutes,
                    'isActive' => $s->is_active,
                ])
                ->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Service::query()->create($this->validated($request));

        return back()->with('success', 'Serviço criado.');
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $service->update($this->validated($request));

        return back()->with('success', 'Serviço salvo.');
    }

    /** Só apaga serviço sem agendamentos; com histórico, desative. */
    public function destroy(Service $service): RedirectResponse
    {
        if (Booking::query()->where('service_id', $service->id)->exists()) {
            return back()->with('error', 'Este serviço tem agendamentos. Desative em vez de excluir.');
        }

        $service->delete();

        return back()->with('success', 'Serviço excluído.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:600'],
            'is_active' => ['boolean'],
        ]);

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'price_cents' => (int) round(((float) $data['price']) * 100),
            'duration_minutes' => (int) $data['duration_minutes'],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
