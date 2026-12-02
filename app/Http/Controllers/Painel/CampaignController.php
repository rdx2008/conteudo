<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Messaging\Campaigns;
use App\Domains\Messaging\MessagingSettings;
use App\Domains\Messaging\WhatsAppInstances;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Campanhas por WhatsApp e reativação de clientes que sumiram (Fase 11).
 */
final class CampaignController extends Controller
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly Campaigns $campaigns,
        private readonly WhatsAppInstances $instances,
    ) {}

    public function index(): Response
    {
        $tenant = $this->current->getOrFail();
        $settings = MessagingSettings::for($tenant);

        return Inertia::render('Painel/Campaigns/Index', [
            'reactivation' => [
                'enabled' => $settings->reactivation(),
                'days' => $settings->reactivationDays(),
                'options' => MessagingSettings::REACTIVATION_DAYS,
                'eligible' => $this->campaigns->count('inactive_'.$settings->reactivationDays()),
            ],
            'segments' => collect(Campaigns::SEGMENTS)->map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => $label,
                'count' => $this->campaigns->count($key),
            ])->values()->all(),
            'whatsappConnected' => $this->instances->sendingInstance($tenant) !== null,
            'sentToday' => $this->campaigns->sentToday(),
            'limits' => [
                'perCampaign' => Campaigns::MAX_RECIPIENTS,
                'reactivationPerDay' => Campaigns::REACTIVATION_PER_DAY,
                'cooldownDays' => Campaigns::COOLDOWN_DAYS,
            ],
            'history' => Campaign::query()->latest('id')->limit(10)->get()->map(function (Campaign $c): array {
                return [
                    'id' => $c->id,
                    'date' => $c->created_at->timezone($this->current->getOrFail()->timezone)->format('d/m/Y H:i'),
                    'segment' => Campaigns::SEGMENTS[$c->segment] ?? $c->segment,
                    'body' => $c->body,
                    'total' => $c->total,
                    ...$this->campaigns->results($c),
                ];
            })->all(),
        ]);
    }

    public function reactivation(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'days' => ['required', 'integer', Rule::in(MessagingSettings::REACTIVATION_DAYS)],
        ]);

        MessagingSettings::save($this->current->getOrFail(), [
            'reactivation' => (bool) $data['enabled'],
            'reactivation_days' => (int) $data['days'],
        ]);

        return back()->with('success', $data['enabled'] ? 'Reativação ligada.' : 'Reativação desligada.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'segment' => ['required', Rule::in(array_keys(Campaigns::SEGMENTS))],
            'body' => ['required', 'string', 'max:800'],
        ], [], ['segment' => 'grupo', 'body' => 'mensagem']);

        $campaign = $this->campaigns->send($data['segment'], $data['body'], $request->user()?->id);

        return back()->with('success', 'Campanha enviada para '.$campaign->total.' '.($campaign->total === 1 ? 'cliente' : 'clientes').'.');
    }
}
