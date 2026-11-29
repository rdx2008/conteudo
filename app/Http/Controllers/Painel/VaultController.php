<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Monetization\VaultAccess;
use App\Domains\Monetization\VaultUploads;
use App\Enums\VaultAccessTier;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\VaultConsent;
use App\Models\VaultGrant;
use App\Models\VaultItem;
use App\Models\VaultMedia;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Packs +18 no painel (escopo T11): packs, mídias com autorização a cada
 * envio, ordem, capa, acesso manual e marca d'água.
 */
final class VaultController extends Controller
{
    public const MAX_IMAGE_KB = 15 * 1024;

    public const MAX_VIDEO_KB = 200 * 1024;

    public function __construct(
        private readonly CurrentTenant $current,
        private readonly VaultAccess $access,
        private readonly VaultUploads $uploads,
    ) {}

    public function index(): Response
    {
        $tenant = $this->current->getOrFail();

        return Inertia::render('Painel/Vault/Index', [
            'items' => VaultItem::query()
                ->withCount(['media', 'grants'])
                ->with('preview')
                ->orderByDesc('is_pinned')
                ->latest('id')
                ->get()
                ->map(fn (VaultItem $i): array => [
                    ...$this->present($i),
                    'mediaCount' => $i->getAttribute('media_count'),
                    'grantsCount' => $i->getAttribute('grants_count'),
                    'previewUrl' => $i->preview !== null ? $this->access->mediaUrl($i->preview, null) : null,
                ])
                ->all(),
            'watermarkName' => $this->uploads->watermarkText($tenant),
            'publicUrl' => $tenant->url('/packs'),
            'tiers' => collect(VaultAccessTier::cases())->map(fn (VaultAccessTier $t) => ['value' => $t->value, 'label' => $t->label()]),
        ]);
    }

    public function show(VaultItem $item): Response
    {
        $tz = $this->current->getOrFail()->timezone;

        return Inertia::render('Painel/Vault/Show', [
            'item' => $this->present($item),
            'media' => $item->media->map(fn (VaultMedia $m): array => [
                'id' => $m->id,
                'type' => $m->type,
                'url' => $this->access->mediaUrl($m, null),
                'sizeMb' => round($m->size_bytes / 1048576, 1),
                'isPreview' => $item->preview_media_id === $m->id,
            ])->all(),
            'grants' => VaultGrant::query()
                ->with('customer')
                ->where('vault_item_id', $item->id)
                ->latest('id')
                ->get()
                ->map(fn (VaultGrant $g): array => [
                    'customerId' => $g->customer_id,
                    'customer' => $g->customer->name,
                    'email' => $g->customer->email,
                    'source' => $g->source === 'manual' ? 'Liberado por você' : 'Compra',
                    'at' => $g->created_at?->copy()->setTimezone($tz)->format('d/m/Y H:i'),
                ])->all(),
            'customers' => Customer::query()->orderBy('name')->limit(500)->get(['id', 'name', 'email']),
            'tiers' => collect(VaultAccessTier::cases())->map(fn (VaultAccessTier $t) => ['value' => $t->value, 'label' => $t->label()]),
            'terms' => VaultConsent::TERMS_TEXT,
            'limits' => ['imageMb' => self::MAX_IMAGE_KB / 1024, 'videoMb' => self::MAX_VIDEO_KB / 1024],
            'publicUrl' => $this->current->getOrFail()->url('/packs/'.$item->id),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $item = VaultItem::query()->create($this->validated($request));

        return to_route('painel.vault.show', $item)->with('success', 'Pack criado. Agora envie as mídias.');
    }

    public function update(Request $request, VaultItem $item): RedirectResponse
    {
        $data = $this->validated($request);

        if ($data['is_published'] && ! $item->media()->exists()) {
            return back()->withErrors(['is_published' => 'Envie pelo menos uma mídia antes de publicar.']);
        }

        $item->update($data);

        return back()->with('success', 'Pack salvo.');
    }

    public function destroy(VaultItem $item): RedirectResponse
    {
        DB::transaction(function () use ($item): void {
            $item->media->each(fn (VaultMedia $m) => $this->uploads->delete($m));
            $item->delete();
        });

        return to_route('painel.module.vault')->with('success', 'Pack excluído, com todas as mídias.');
    }

    /** Envio com a declaração obrigatória (decisão D5). */
    public function upload(Request $request, VaultItem $item): RedirectResponse
    {
        $request->validate([
            'files' => ['array', 'max:20'],
            'files.*' => ['file', 'mimetypes:'.implode(',', [...VaultUploads::IMAGE_MIMES, ...VaultUploads::VIDEO_MIMES])],
            'external_urls' => ['array', 'max:20'],
            'external_urls.*' => ['url:https', 'max:1000'],
            'consent' => ['accepted'],
        ], [
            'consent.accepted' => 'Marque a declaração de autorização para enviar.',
            'files.*.mimetypes' => 'Formato não aceito. Envie JPG, PNG, WEBP, MP4, WEBM ou MOV.',
        ], ['files' => 'arquivos', 'external_urls.*' => 'link']);

        /** @var list<UploadedFile> $files */
        $files = array_values($request->file('files', []));
        /** @var list<string> $urls */
        $urls = array_values(array_filter((array) $request->input('external_urls', [])));

        foreach ($files as $i => $file) {
            $isImage = in_array($file->getMimeType(), VaultUploads::IMAGE_MIMES, true);
            $limit = $isImage ? self::MAX_IMAGE_KB : self::MAX_VIDEO_KB;

            if ($file->getSize() > $limit * 1024) {
                return back()->withErrors(["files.$i" => sprintf('%s passa do limite de %d MB.', $file->getClientOriginalName(), $limit / 1024)]);
            }
        }

        if ($files === [] && $urls === []) {
            return back()->withErrors(['files' => 'Escolha pelo menos um arquivo ou link.']);
        }

        $created = $this->uploads->store(
            $this->current->getOrFail(),
            $item,
            $files,
            $urls,
            $request->user()?->id,
            $request->ip(),
            $request->userAgent(),
        );

        return back()->with('success', sprintf('%d mídia(s) enviada(s).', count($created)));
    }

    public function move(Request $request, VaultItem $item, VaultMedia $media): RedirectResponse
    {
        abort_unless($media->vault_item_id === $item->id, 404);
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        DB::transaction(function () use ($item, $media, $direction): void {
            $ids = $item->media()->pluck('id')->all();
            $index = array_search($media->id, $ids, true);

            if (! is_int($index)) {
                return;
            }

            $swap = $direction === 'up' ? $index - 1 : $index + 1;

            if (! isset($ids[$swap])) {
                return;
            }

            [$ids[$index], $ids[$swap]] = [$ids[$swap], $ids[$index]];

            foreach ($ids as $position => $id) {
                VaultMedia::query()->whereKey($id)->update(['position' => $position + 1]);
            }
        });

        return back();
    }

    public function preview(VaultItem $item, VaultMedia $media): RedirectResponse
    {
        abort_unless($media->vault_item_id === $item->id && $media->type === 'image', 404);
        $item->forceFill(['preview_media_id' => $media->id])->save();

        return back()->with('success', 'Capa do pack trocada.');
    }

    public function destroyMedia(VaultItem $item, VaultMedia $media): RedirectResponse
    {
        abort_unless($media->vault_item_id === $item->id, 404);
        $this->uploads->delete($media);

        if (! $item->media()->exists()) {
            $item->forceFill(['is_published' => false])->save();
        }

        return back()->with('success', 'Mídia excluída.');
    }

    public function grant(Request $request, VaultItem $item): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('tenant_customers', 'id')->where('tenant_id', $this->current->getOrFail()->id)],
        ], [], ['customer_id' => 'cliente']);

        $customer = Customer::query()->findOrFail($request->integer('customer_id'));
        $this->access->grant($customer, $item, 'manual', actorId: $request->user()?->id);

        return back()->with('success', 'Acesso liberado para '.$customer->name.'.');
    }

    public function revoke(VaultItem $item, Customer $customer): RedirectResponse
    {
        $this->access->revoke($customer, $item);

        return back()->with('success', 'Acesso removido.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(['watermark_name' => ['required', 'string', 'max:60']], [], ['watermark_name' => "nome na marca d'água"]);
        $tenant = $this->current->getOrFail();
        $settings = $tenant->settings ?? [];
        $settings['vault'] = [...($settings['vault'] ?? []), 'watermark_name' => trim($data['watermark_name'])];
        $tenant->forceFill(['settings' => $settings])->save();

        return back()->with('success', "Marca d'água salva. Vale para as próximas imagens enviadas.");
    }

    /** @return array<string, mixed> */
    private function present(VaultItem $item): array
    {
        return [
            'id' => $item->id,
            'title' => $item->title,
            'description' => $item->description,
            'accessTier' => $item->access_tier->value,
            'accessLabel' => $item->access_tier->label(),
            'priceCents' => $item->price_cents,
            'watermark' => $item->watermark,
            'isPinned' => $item->is_pinned,
            'isPublished' => $item->is_published,
            'views' => $item->views,
            'favorites' => $item->favorites_count,
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:3000'],
            'access_tier' => ['required', Rule::enum(VaultAccessTier::class)],
            'price' => ['nullable', 'numeric', 'min:0', 'max:100000', 'required_if:access_tier,purchase'],
            'watermark' => ['boolean'],
            'is_pinned' => ['boolean'],
            'is_published' => ['boolean'],
        ], [
            'price.required_if' => 'Informe o preço do pack.',
        ], ['title' => 'título', 'price' => 'preço']);

        $tier = VaultAccessTier::from($data['access_tier']);
        $price = $tier === VaultAccessTier::Purchase ? (int) round(((float) $data['price']) * 100) : 0;

        if ($tier === VaultAccessTier::Purchase && $price < 100) {
            throw ValidationException::withMessages(['price' => 'O preço mínimo é R$ 1,00.']);
        }

        return [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'access_tier' => $tier,
            'price_cents' => $price,
            'watermark' => (bool) ($data['watermark'] ?? true),
            'is_pinned' => (bool) ($data['is_pinned'] ?? false),
            'is_published' => (bool) ($data['is_published'] ?? false),
        ];
    }
}
