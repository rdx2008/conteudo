<?php

namespace App\Http\Controllers\Tenant;

use App\Domains\Monetization\AgeGate;
use App\Domains\Monetization\CustomerAuth;
use App\Domains\Monetization\VaultAccess;
use App\Domains\Monetization\VaultUploads;
use App\Domains\Payments\Checkout;
use App\Domains\Payments\CheckoutException;
use App\Enums\VaultAccessTier;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Concerns\ResolvesBuyer;
use App\Models\VaultFavorite;
use App\Models\VaultItem;
use App\Models\VaultMedia;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Packs +18 no site da profissional (escopo T11). Nada é mostrado antes
 * da confirmação de maioridade. Mídias saem por URL assinada de 30 min.
 */
final class VaultController extends Controller
{
    use ResolvesBuyer;

    public function __construct(
        private readonly CurrentTenant $current,
        private readonly CustomerAuth $auth,
        private readonly AgeGate $age,
        private readonly VaultAccess $access,
    ) {}

    public function gate(Request $request): View|RedirectResponse
    {
        if ($this->age->passed()) {
            return redirect($this->safeNext($request));
        }

        return view('tenant.vault.gate', [
            'tenant' => $this->current->getOrFail(),
            'next' => $this->safeNext($request),
        ]);
    }

    public function confirmAge(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'birthdate' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'accept' => ['accepted'],
        ], [
            'accept.accepted' => 'Para continuar, aceite os termos.',
        ], ['birthdate' => 'data de nascimento']);

        $birthdate = CarbonImmutable::parse($data['birthdate']);

        if (! AgeGate::isAdult($birthdate)) {
            return back()->withErrors(['birthdate' => 'Conteúdo exclusivo para maiores de 18 anos.']);
        }

        $this->age->confirm($birthdate);

        return redirect($this->safeNext($request));
    }

    public function index(): View|RedirectResponse
    {
        if (! $this->age->passed()) {
            return to_route('vault.gate');
        }

        $customer = $this->auth->current();

        $items = VaultItem::query()
            ->published()
            ->with('preview')
            ->withCount('media')
            ->orderByDesc('is_pinned')
            ->latest('id')
            ->get();

        return view('tenant.vault.index', [
            'tenant' => $this->current->getOrFail(),
            'items' => $items,
            'customer' => $customer,
            'unlocked' => $items->mapWithKeys(fn (VaultItem $i) => [$i->id => $this->access->canView($customer, $i)]),
            'previews' => $items->mapWithKeys(fn (VaultItem $i) => [
                $i->id => $i->preview !== null && $this->access->canView($customer, $i)
                    ? $this->access->mediaUrl($i->preview, $customer)
                    : null,
            ]),
        ]);
    }

    public function show(Request $request, VaultItem $item): View|RedirectResponse
    {
        abort_unless($item->is_published, 404);

        if (! $this->age->passed()) {
            return to_route('vault.gate', ['para' => $request->getRequestUri()]);
        }

        $customer = $this->auth->current();
        $canView = $this->access->canView($customer, $item);

        // Uma visualização por sessão.
        $seen = 'vault_seen.'.$item->id;
        if (! $request->session()->has($seen)) {
            $request->session()->put($seen, true);
            $item->incrementQuietly('views');
        }

        $media = $canView
            ? $item->media->map(fn (VaultMedia $m): array => [
                'type' => $m->type,
                'url' => $this->access->mediaUrl($m, $customer),
            ])
            : collect();

        return view('tenant.vault.show', [
            'tenant' => $this->current->getOrFail(),
            'item' => $item,
            'customer' => $customer,
            'canView' => $canView,
            'media' => $media,
            'mediaCount' => $item->media->count(),
            'isFavorite' => $customer !== null && VaultFavorite::query()->where('customer_id', $customer->id)->where('vault_item_id', $item->id)->exists(),
            'canSell' => app(Checkout::class)->isAvailable(),
        ]);
    }

    public function buy(Request $request, VaultItem $item, Checkout $checkout): RedirectResponse
    {
        abort_unless($item->is_published && $item->access_tier === VaultAccessTier::Purchase, 404);

        if (! $this->age->passed()) {
            return to_route('vault.gate', ['para' => route('vault.show', $item, false)]);
        }

        if (! $checkout->isAvailable()) {
            throw new CheckoutException('O pagamento online está indisponível no momento. Fale com a profissional.');
        }

        $customer = $this->buyer($request);

        if ($this->access->canView($customer, $item)) {
            return back()->with('success', 'Você já tem acesso a este pack. Entre na sua conta para ver.');
        }

        $order = $checkout->orderForProduct($customer, 'vault_item', $item, 'Pack '.$item->title, $item->price_cents);

        return to_route('checkout.show', ['token' => $order->token]);
    }

    public function favorite(VaultItem $item): RedirectResponse
    {
        $customer = $this->auth->current() ?? abort(403);
        abort_unless($item->is_published, 404);

        DB::transaction(function () use ($customer, $item): void {
            $existing = VaultFavorite::query()->where('customer_id', $customer->id)->where('vault_item_id', $item->id)->first();

            if ($existing !== null) {
                $existing->delete();
                VaultItem::query()->whereKey($item->id)->where('favorites_count', '>', 0)->decrement('favorites_count');
            } else {
                VaultFavorite::query()->create(['customer_id' => $customer->id, 'vault_item_id' => $item->id]);
                VaultItem::query()->whereKey($item->id)->increment('favorites_count');
            }
        });

        return back();
    }

    /**
     * Entrega da mídia. A URL é assinada (signed:relative), vence em 30 min
     * e só vale para o cliente que a recebeu; o acesso é conferido de novo.
     */
    public function media(Request $request, VaultMedia $media): Response
    {
        $customer = $this->auth->current();

        abort_unless((int) $request->query('c') === ($customer->id ?? 0), 403);
        abort_unless($media->item->is_published || $this->isMember($request), 404);
        abort_unless($this->access->canView($customer, $media->item) || $this->isMember($request), 403);

        $path = $media->item->watermark && $media->watermarked_path !== null ? $media->watermarked_path : $media->storage_path;
        abort_if($path === null || ! Storage::disk(VaultUploads::DISK)->exists($path), 404);

        return Storage::disk(VaultUploads::DISK)->response($path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    /** A profissional pré-visualiza os próprios packs pelo painel. */
    private function isMember(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && $this->current->getOrFail()->isMember($user);
    }

    private function safeNext(Request $request): string
    {
        $next = (string) $request->input('para', '/packs');

        return str_starts_with($next, '/') && ! str_starts_with($next, '//') ? $next : '/packs';
    }
}
