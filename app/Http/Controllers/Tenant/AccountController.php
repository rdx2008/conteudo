<?php

namespace App\Http\Controllers\Tenant;

use App\Domains\Messaging\CustomerNotifier;
use App\Domains\Monetization\CustomerAuth;
use App\Domains\Monetization\VipMemberships;
use App\Domains\Privacy\CustomerPrivacy;
use App\Domains\Scheduling\Loyalty;
use App\Domains\Scheduling\Wallet;
use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\VaultFavorite;
use App\Models\VaultGrant;
use App\Models\VideoSession;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Área do cliente (escopo C1): entrada por link mágico, próximos
 * agendamentos, saldo de créditos, VIP e packs liberados.
 */
final class AccountController extends Controller
{
    public function __construct(
        private readonly CustomerAuth $auth,
        private readonly CurrentTenant $current,
    ) {}

    public function login(): View|RedirectResponse
    {
        if ($this->auth->current() !== null) {
            return to_route('account.index');
        }

        return view('tenant.account.login', ['tenant' => $this->current->getOrFail()]);
    }

    /** Sempre a mesma resposta, exista ou não o e-mail: não revela quem é cliente. */
    public function sendLink(Request $request, CustomerNotifier $notifier): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);

        $customer = Customer::query()
            ->where('email', mb_strtolower(trim($data['email'])))
            ->where('is_blocked', false)
            ->first();

        if ($customer !== null) {
            $notifier->loginLink($customer);
        }

        return back()->with('success', 'Se este e-mail tiver cadastro, enviamos um link de acesso pelo WhatsApp e por e-mail. Ele vale por 30 minutos.');
    }

    /**
     * Link mágico (assinatura validada pelo "signed:relative"). Abrir não
     * gasta o link: a prévia automática do WhatsApp e do e-mail também abre.
     * A página entra sozinha num instante (POST), sem nada para digitar.
     */
    public function access(Request $request, Customer $customer): View|RedirectResponse
    {
        abort_if($customer->is_blocked, 403);

        if ($this->auth->current()?->is($customer) === true) {
            return redirect($this->target($request));
        }

        return view('tenant.account.access', [
            'tenant' => $this->current->getOrFail(),
            'action' => $request->getRequestUri(),
        ]);
    }

    public function accessConfirm(Request $request, Customer $customer): RedirectResponse
    {
        abort_if($customer->is_blocked, 403);

        if ($this->auth->current()?->is($customer) !== true) {
            if (! $this->auth->consume($customer, (string) $request->query('n', ''))) {
                return to_route('account.login')->withErrors(['email' => 'Este link já foi usado ou venceu. Peça um novo abaixo, chega na hora.']);
            }

            $this->auth->login($customer);
        }

        return redirect($this->target($request));
    }

    /** Parar as mensagens: abre sem login, desliga com um toque. */
    public function optOut(Customer $customer): View
    {
        return view('tenant.account.optout', ['tenant' => $this->current->getOrFail(), 'done' => false]);
    }

    public function optOutConfirm(Customer $customer, CustomerPrivacy $privacy): View
    {
        $privacy->setWhatsApp($customer, false);

        return view('tenant.account.optout', ['tenant' => $this->current->getOrFail(), 'done' => true]);
    }

    /** Só caminho interno: nada de redirecionar para outro site. */
    private function target(Request $request): string
    {
        $to = (string) $request->query('para', '/conta');

        return str_starts_with($to, '/') && ! str_starts_with($to, '//') ? $to : '/conta';
    }

    public function index(Wallet $wallet, VipMemberships $vip): View
    {
        $customer = $this->customer();
        $tenant = $this->current->getOrFail();
        $tz = $tenant->timezone;

        $upcoming = Booking::query()
            ->with('service')
            ->where('customer_id', $customer->id)
            ->whereIn('status', BookingStatus::activeValues())
            ->where('ends_at', '>', CarbonImmutable::now()->utc())
            ->orderBy('starts_at')
            ->limit(10)
            ->get();

        $packages = CustomerPackage::query()
            ->with('package')
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->limit(10)
            ->get();

        $grants = VaultGrant::query()
            ->with('item')
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->get()
            ->filter(fn (VaultGrant $g) => $g->item->is_published);

        $favorites = VaultFavorite::query()->where('customer_id', $customer->id)->pluck('vault_item_id');

        return view('tenant.account.index', [
            'tenant' => $tenant,
            'customer' => $customer,
            'tz' => $tz,
            'balanceMinutes' => $wallet->balance($customer),
            'loyalty' => app(Loyalty::class)->card($customer),
            'videoMinutes' => $wallet->balance($customer, Wallet::KIND_VIDEO),
            'videoSessions' => VideoSession::query()
                ->with('booking.service')
                ->where('customer_id', $customer->id)
                ->whereIn('status', ['scheduled', 'started'])
                ->orderBy('scheduled_start')
                ->get(),
            'upcoming' => $upcoming,
            'packages' => $packages,
            'vip' => $vip->current($customer),
            'grants' => $grants,
            'favoriteIds' => $favorites->all(),
        ]);
    }

    /** LGPD: a cliente baixa tudo o que a profissional guarda sobre ela. */
    public function exportData(CustomerPrivacy $privacy): JsonResponse
    {
        $customer = $this->customer();

        return response()->json($privacy->export($customer, 'cliente'), 200, [
            'Content-Disposition' => 'attachment; filename="meus-dados.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Aceitar ou recusar os avisos por WhatsApp. */
    public function whatsapp(Request $request, CustomerPrivacy $privacy): RedirectResponse
    {
        $accept = $request->boolean('aceitar');
        $privacy->setWhatsApp($this->customer(), $accept);

        return back()->with('success', $accept
            ? 'Pronto: você volta a receber os avisos pelo WhatsApp.'
            : 'Pronto: não vamos mais mandar avisos pelo WhatsApp. Os avisos importantes seguem por e-mail.');
    }

    /** LGPD: a cliente apaga a própria conta nesta profissional. */
    public function destroy(Request $request, CustomerPrivacy $privacy): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']]);

        $privacy->erase($this->customer(), 'cliente');
        $this->auth->logout();

        return to_route('tenant.site')->with('success', 'Seus dados foram removidos.');
    }

    public function logout(): RedirectResponse
    {
        $this->auth->logout();

        return to_route('tenant.site');
    }

    private function customer(): Customer
    {
        return $this->auth->current() ?? abort(403);
    }
}
