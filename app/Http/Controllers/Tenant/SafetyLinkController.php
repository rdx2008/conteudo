<?php

namespace App\Http\Controllers\Tenant;

use App\Domains\Safety\SafetyCheckIns;
use App\Domains\Safety\SafetySettings;
use App\Http\Controllers\Controller;
use App\Models\SafetyCheck;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Link de segurança do atendimento, sem login (chega no WhatsApp dela):
 * "Terminei, está tudo bem" e "Preciso de ajuda".
 */
final class SafetyLinkController extends Controller
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly SafetyCheckIns $checkIns,
    ) {}

    public function show(string $token): View
    {
        $check = $this->find($token);
        $tenant = $this->current->getOrFail();
        $tz = $tenant->timezone;
        $booking = $check->booking;

        return view('safety.show', [
            'tenant' => $tenant,
            'check' => $check,
            'contact' => SafetySettings::for($tenant)->contactName(),
            'client' => strtok($booking->customer->name, ' '),
            'service' => $booking->service->name,
            'start' => $booking->starts_at->copy()->setTimezone($tz)->format('H:i'),
            'end' => $booking->ends_at->copy()->setTimezone($tz)->format('H:i'),
            'due' => $check->due_at->copy()->setTimezone($tz)->format('H:i'),
        ]);
    }

    public function ok(string $token): RedirectResponse
    {
        $this->checkIns->ok($this->current->getOrFail(), $this->find($token));

        return back()->with('safety', 'ok');
    }

    public function help(string $token): RedirectResponse
    {
        $this->checkIns->help($this->current->getOrFail(), $this->find($token));

        return back()->with('safety', 'help');
    }

    private function find(string $token): SafetyCheck
    {
        return $this->checkIns->findByToken($token) ?? abort(404);
    }
}
