<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Messaging\WhatsAppInstances;
use App\Domains\Safety\SafetyCheckIns;
use App\Domains\Safety\SafetySettings;
use App\Http\Controllers\Controller;
use App\Models\SafetyCheck;
use App\Support\Phone;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Segurança: contato de confiança que acompanha cada atendimento.
 */
final class SafetyController extends Controller
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function index(SafetyCheckIns $checkIns): Response
    {
        $tenant = $this->current->getOrFail();
        $settings = SafetySettings::for($tenant);
        $tz = $tenant->timezone;

        $history = SafetyCheck::query()
            ->with(['booking.customer'])
            ->latest('started_at')
            ->limit(10)
            ->get()
            ->map(fn (SafetyCheck $c): array => [
                'id' => $c->id,
                'when' => $c->started_at?->copy()->setTimezone($tz)->isoFormat('ddd, DD/MM [às] HH:mm'),
                'client' => strtok($c->booking->customer->name, ' '),
                'status' => match (true) {
                    $c->help_at !== null => 'help',
                    $c->alerted_at !== null && $c->ok_at === null => 'alert',
                    $c->ok_at !== null => 'ok',
                    default => 'open',
                },
            ])
            ->all();

        $open = $checkIns->current();

        return Inertia::render('Painel/Safety/Index', [
            'settings' => $settings->values,
            'graceOptions' => SafetySettings::GRACE_OPTIONS,
            'platformWhatsApp' => WhatsAppInstances::platformInstance() !== null,
            'hasOwnWhatsApp' => Phone::whatsapp($tenant->whatsapp) !== null,
            'history' => $history,
            'openUrl' => $open !== null ? SafetyCheckIns::url($tenant, $open) : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(SafetySettings::RULES, [], [
            'contact_name' => 'nome do contato',
            'contact_phone' => 'WhatsApp do contato',
            'place' => 'local',
        ]);

        if ((bool) $data['enabled'] && Phone::whatsapp($data['contact_phone'] ?? null) === null) {
            throw ValidationException::withMessages(['contact_phone' => 'Informe um WhatsApp com DDD, por exemplo (11) 98765-4321.']);
        }

        SafetySettings::save($this->current->getOrFail(), $data);

        return back()->with('success', (bool) $data['enabled']
            ? 'Contato de confiança ligado. Ele recebe um aviso quando cada atendimento começar.'
            : 'Contato de confiança desligado.');
    }
}
