<?php

namespace App\Http\Controllers\Tenant;

use App\Domains\Monetization\CustomerAuth;
use App\Domains\Video\Jitsi;
use App\Domains\Video\VideoSessions;
use App\Http\Controllers\Controller;
use App\Models\VideoSession;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sala de vídeo /sala/{sessão} (escopo T12): Jitsi IFrame API com JWT
 * curto por participante. A profissional entra como moderadora; o cliente,
 * logado na área do cliente, como participante.
 */
final class RoomController extends Controller
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly CustomerAuth $auth,
        private readonly VideoSessions $sessions,
        private readonly Jitsi $jitsi,
    ) {}

    public function show(Request $request, VideoSession $session): View|RedirectResponse
    {
        $role = $this->role($request, $session);

        if ($role === null) {
            session()->put('url.intended', $request->fullUrl());

            return to_route('account.login')->with('success', 'Entre na sua conta para acessar a sala.');
        }

        $session->load('booking.service', 'customer');
        $session = $this->sessions->tick($session);
        $tenant = $this->current->getOrFail();
        $canJoin = $this->sessions->canJoin($session) && $this->jitsi->configured();

        $name = $role === 'pro' ? (string) $request->user()?->name : $session->customer->name;
        $token = $canJoin ? $this->jitsi->token(
            $session->room_name,
            ['id' => $role.'-'.($role === 'pro' ? $request->user()?->id : $session->customer_id), 'name' => $name, 'email' => $role === 'pro' ? $request->user()?->email : $session->customer->email],
            moderator: $role === 'pro',
            ttlSeconds: ($session->scheduled_duration + 20) * 60,
        ) : null;

        return view('tenant.room.show', [
            'tenant' => $tenant,
            'session' => $session,
            'role' => $role,
            'canJoin' => $canJoin,
            'jitsiConfigured' => $this->jitsi->configured(),
            'jitsiDomain' => $this->jitsi->domain(),
            'jitsiScript' => $this->jitsi->externalApiUrl(),
            'token' => $token,
            'displayName' => $name,
            'opensAt' => $this->sessions->opensAt($session)->setTimezone($tenant->timezone),
            'start' => $session->scheduled_start->copy()->setTimezone($tenant->timezone),
            'state' => $this->sessions->state($session),
            'backUrl' => $role === 'pro' ? route('painel.module.streaming') : route('account.index'),
        ]);
    }

    public function join(Request $request, VideoSession $session): JsonResponse
    {
        $role = $this->role($request, $session) ?? abort(403);
        abort_unless($this->sessions->canJoin($session->load('booking')), 409, 'A sala não está aberta agora.');

        $this->sessions->join($session, $role);

        return response()->json($this->sessions->state($session));
    }

    public function heartbeat(Request $request, VideoSession $session): JsonResponse
    {
        $role = $this->role($request, $session) ?? abort(403);

        $session = $this->sessions->heartbeat($session->load('booking'), $role);

        return response()->json($this->sessions->state($session));
    }

    public function end(Request $request, VideoSession $session): JsonResponse
    {
        $role = $this->role($request, $session) ?? abort(403);

        $session = $this->sessions->end($session->load('booking'), $role);

        return response()->json($this->sessions->state($session));
    }

    /** @return 'pro'|'client'|null */
    private function role(Request $request, VideoSession $session): ?string
    {
        $user = $request->user();

        if ($user !== null && $this->current->getOrFail()->isMember($user)) {
            return 'pro';
        }

        return $this->auth->current()?->id === $session->customer_id ? 'client' : null;
    }
}
