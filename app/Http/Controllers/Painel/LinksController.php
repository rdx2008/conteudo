<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Links\LinkBio;
use App\Domains\Links\ShortLinks;
use App\Domains\Site\PublicMedia;
use App\Enums\LinkButtonType;
use App\Http\Controllers\Controller;
use App\Models\LinkButton;
use App\Models\LinkPage;
use App\Models\ShortLink;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Editor do link na bio (escopo T13): perfil, estilo, botões e contagem
 * de visitas e cliques.
 */
final class LinksController extends Controller
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly LinkBio $bio,
        private readonly ShortLinks $shortLinks,
        private readonly PublicMedia $media,
    ) {}

    public function index(): Response
    {
        $tenant = $this->current->getOrFail();
        $page = $this->bio->page($tenant);
        // Cria os botões que faltam e garante os links curtos atualizados.
        $this->bio->visibleButtons($tenant);
        $clicks = ShortLink::query()->where('tenant_id', $tenant->id)->pluck('clicks', 'id');

        return Inertia::render('Painel/Links/Index', [
            'pageUrl' => $tenant->url('/l'),
            'shortUrl' => $this->bio->pageShortUrl($tenant),
            'visits' => $page->visits,
            'profile' => [
                'name' => $page->profileValue('name') ?? '',
                'bio' => $page->profileValue('bio') ?? '',
                'instagram' => $page->profileValue('instagram') ?? '',
                'photo' => $page->profileValue('photo'),
            ],
            'style' => [
                'accent' => $page->styleValue('accent', '#d4af37'),
                'shape' => $page->styleValue('shape', 'pill'),
                'background' => $page->styleValue('background', 'noir'),
            ],
            'shapes' => LinkPage::SHAPES,
            'backgrounds' => LinkPage::BACKGROUNDS,
            'buttons' => LinkButton::query()->orderBy('position')->get()->map(fn (LinkButton $b): array => [
                'id' => $b->id,
                'type' => $b->type->value,
                'icon' => $b->type->icon(),
                'label' => $b->label,
                'url' => $b->url,
                'isActive' => $b->is_active,
                'available' => $this->bio->available($tenant, $b),
                'target' => $this->bio->targetUrl($tenant, $page, $b),
                'clicks' => $b->short_link_id !== null ? (int) ($clicks[$b->short_link_id] ?? 0) : 0,
                'custom' => $b->type === LinkButtonType::Custom,
            ])->all(),
            'maxCustom' => LinkButtonType::MAX_CUSTOM,
            'tenantName' => $tenant->name,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'bio' => ['nullable', 'string', 'max:300'],
            'instagram' => ['nullable', 'string', 'max:40', 'regex:/^@?[A-Za-z0-9._]+$/'],
            'accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'shape' => ['required', Rule::in(array_keys(LinkPage::SHAPES))],
            'background' => ['required', Rule::in(array_keys(LinkPage::BACKGROUNDS))],
        ], [], ['accent' => 'cor', 'shape' => 'formato', 'background' => 'fundo']);

        $page = $this->bio->page($this->current->getOrFail());
        $page->update([
            'profile' => array_merge($page->profile ?? [], [
                'name' => $data['name'] ?? null,
                'bio' => $data['bio'] ?? null,
                'instagram' => isset($data['instagram']) ? ltrim($data['instagram'], '@') : null,
            ]),
            'style' => [
                'accent' => strtolower($data['accent']),
                'shape' => $data['shape'],
                'background' => $data['background'],
            ],
        ]);

        return back()->with('success', 'Link na bio salvo.');
    }

    public function photo(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.PublicMedia::IMAGE_MAX_KB]], [], ['file' => 'foto']);
        $file = $request->file('file');
        abort_if($file === null || is_array($file), 422);

        $tenant = $this->current->getOrFail();
        $page = $this->bio->page($tenant);
        $previous = $page->profileValue('photo');

        $path = $this->media->storeImage($file, 'links/'.$tenant->id, 600);
        $page->update(['profile' => array_merge($page->profile ?? [], ['photo' => $this->media->url($path)])]);
        $this->media->delete($previous);

        return back()->with('success', 'Foto enviada.');
    }

    public function storeButton(Request $request): RedirectResponse
    {
        $customs = LinkButton::query()->where('type', LinkButtonType::Custom)->count();
        if ($customs >= LinkButtonType::MAX_CUSTOM) {
            return back()->with('error', sprintf('Você pode ter até %d botões livres.', LinkButtonType::MAX_CUSTOM));
        }

        $data = $this->validatedCustom($request);

        LinkButton::query()->create([
            'type' => LinkButtonType::Custom,
            'label' => $data['label'],
            'url' => $data['url'],
            'position' => (int) LinkButton::query()->max('position') + 1,
        ]);

        return back()->with('success', 'Botão criado.');
    }

    public function updateButton(Request $request, LinkButton $button): RedirectResponse
    {
        if ($button->type === LinkButtonType::Custom) {
            $data = $this->validatedCustom($request);
            $button->fill(['label' => $data['label'], 'url' => $data['url']]);
        } else {
            $button->label = $request->validate(['label' => ['required', 'string', 'max:60']], [], ['label' => 'texto'])['label'];
        }

        $button->is_active = $request->boolean('is_active');
        $button->save();

        return back()->with('success', 'Botão salvo.');
    }

    public function destroyButton(LinkButton $button): RedirectResponse
    {
        abort_unless($button->type === LinkButtonType::Custom, 403);
        $button->shortLink?->delete();
        $button->delete();

        return back()->with('success', 'Botão excluído.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        foreach (array_values($ids) as $position => $id) {
            LinkButton::query()->whereKey($id)->update(['position' => $position + 1]);
        }

        return back();
    }

    public function resetStats(): RedirectResponse
    {
        $tenant = $this->current->getOrFail();
        $this->bio->page($tenant)->forceFill(['visits' => 0])->save();
        $this->shortLinks->resetClicks($tenant);

        return back()->with('success', 'Visitas e cliques zerados.');
    }

    /** @return array{label: string, url: string} */
    private function validatedCustom(Request $request): array
    {
        /** @var array{label: string, url: string} */
        return $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'url' => ['required', 'url:https,http', 'max:2000'],
        ], [], ['label' => 'texto', 'url' => 'endereço']);
    }
}
