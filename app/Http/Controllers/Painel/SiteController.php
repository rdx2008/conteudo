<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Site\PublicMedia;
use App\Domains\Site\SiteTemplates;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Editor do site público (escopo T17): modelo, textos, fotos, vídeo da
 * capa, ordem das seções e SEO.
 */
final class SiteController extends Controller
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly SiteTemplates $templates,
        private readonly PublicMedia $media,
    ) {}

    public function index(): Response
    {
        $tenant = $this->current->getOrFail();
        $tenant->loadMissing('plan');
        $saved = $this->templates->saved($tenant);
        $defaults = SiteTemplates::defaults();

        return Inertia::render('Painel/Site/Index', [
            'template' => $this->templates->key($tenant),
            'templates' => collect(SiteTemplates::CATALOG)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values(),
            'texts' => collect(SiteTemplates::TEXT_FIELDS)->map(fn (int $max, string $key): array => [
                'value' => is_string($saved[$key] ?? null) ? $saved[$key] : '',
                'placeholder' => $defaults[$key] ?? '',
                'max' => $max,
            ]),
            'media' => collect(SiteTemplates::MEDIA_FIELDS)->map(fn (bool $video, string $key): array => [
                'url' => is_string($saved[$key] ?? null) ? $saved[$key] : $defaults[$key],
                'custom' => is_string($saved[$key] ?? null),
                'video' => $video,
            ]),
            'sections' => $this->templates->sectionsForEditor($tenant),
            'siteUrl' => $tenant->url('/'),
            'tenantName' => $tenant->name,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $tenant = $this->current->getOrFail();

        $rules = [
            'template' => ['required', Rule::in(array_keys(SiteTemplates::CATALOG))],
            'sections' => ['required', 'array'],
            'sections.*.key' => ['required', Rule::in(array_keys(SiteTemplates::SECTIONS))],
            'sections.*.visible' => ['required', 'boolean'],
        ];
        foreach (SiteTemplates::TEXT_FIELDS as $field => $max) {
            $rules['texts.'.$field] = ['nullable', 'string', 'max:'.$max];
        }

        $data = $request->validate($rules, [], ['template' => 'modelo']);

        $values = ['template' => $data['template']];
        foreach (SiteTemplates::TEXT_FIELDS as $field => $max) {
            $value = trim((string) ($data['texts'][$field] ?? ''));
            $values[$field] = $value === '' ? null : $value;
        }

        /** @var list<array{key: string, visible: bool}> $input */
        $input = $data['sections'];
        $sections = collect($input);
        $values['sections'] = $sections->pluck('key')->unique()->values()->all();
        $values['hidden_sections'] = $sections->where('visible', false)->pluck('key')->values()->all();

        $this->templates->save($tenant, $values);

        return back()->with('success', 'Site salvo.');
    }

    public function upload(Request $request, string $field): RedirectResponse
    {
        abort_unless(array_key_exists($field, SiteTemplates::MEDIA_FIELDS), 404);
        $tenant = $this->current->getOrFail();
        $video = SiteTemplates::MEDIA_FIELDS[$field];

        $request->validate([
            'file' => $video
                ? ['required', 'file', 'mimetypes:video/mp4,video/webm', 'max:'.PublicMedia::VIDEO_MAX_KB]
                : ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.PublicMedia::IMAGE_MAX_KB],
        ], [], ['file' => $video ? 'vídeo' : 'foto']);

        $file = $request->file('file');
        abort_if($file === null || is_array($file), 422);

        $dir = 'sites/'.$tenant->id;
        $path = $video
            ? $this->media->storeVideo($file, $dir)
            : $this->media->storeImage($file, $dir, $field === 'logo' ? 800 : 1920);

        $previous = $this->templates->saved($tenant)[$field] ?? null;
        $this->templates->save($tenant, [$field => $this->media->url($path)]);
        $this->media->delete(is_string($previous) ? $previous : null);

        return back()->with('success', $video ? 'Vídeo enviado.' : 'Foto enviada.');
    }

    public function removeMedia(string $field): RedirectResponse
    {
        abort_unless(array_key_exists($field, SiteTemplates::MEDIA_FIELDS), 404);
        $tenant = $this->current->getOrFail();

        $previous = $this->templates->saved($tenant)[$field] ?? null;
        $this->templates->save($tenant, [$field => null]);
        $this->media->delete(is_string($previous) ? $previous : null);

        return back()->with('success', $field === 'logo' ? 'Logo removido.' : 'Voltou para a mídia padrão do modelo.');
    }
}
