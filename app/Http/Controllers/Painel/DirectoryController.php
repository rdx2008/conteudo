<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Directory\DirectoryListings;
use App\Domains\Site\PublicMedia;
use App\Http\Controllers\Controller;
use App\Models\DirectoryListing;
use App\Models\MassageType;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Anúncio no diretório da rede, editado pela própria profissional
 * (escopo P9; no legado essa tela nunca existiu).
 */
final class DirectoryController extends Controller
{
    public function __construct(
        private readonly CurrentTenant $current,
        private readonly DirectoryListings $listings,
    ) {}

    public function index(): Response
    {
        $listing = $this->listings->forTenant($this->current->getOrFail());
        $listing->loadMissing(['city', 'neighborhood', 'types']);

        $directoryHost = (string) config('platform.hosts.directory');
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);
        $base = (app()->isProduction() ? 'https' : request()->getScheme()).'://'.$directoryHost.(is_int($port) && ! in_array($port, [80, 443], true) ? ':'.$port : '');

        return Inertia::render('Painel/Directory/Index', [
            'listing' => [
                'title' => $listing->title,
                'description' => $listing->description ?? '',
                'city' => $listing->city->name ?? '',
                'state' => $listing->city->state ?? '',
                'neighborhood' => $listing->neighborhood->name ?? '',
                'types' => $listing->types->pluck('id')->all(),
                'cover' => $listing->coverUrl(),
                'photos' => $listing->photoUrls(),
                'status' => $listing->status->value,
                'statusLabel' => $listing->status->getLabel(),
                'tone' => $listing->status->tone(),
                'autoHidden' => $listing->auto_hidden,
                'rejectionReason' => $listing->rejection_reason,
                'views' => $listing->views,
                'bookingClicks' => $listing->booking_clicks,
                'publicUrl' => $base.'/anuncio/'.$listing->slug,
            ],
            'types' => MassageType::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'maxPhotos' => DirectoryListing::MAX_PHOTOS,
            'moderated' => (bool) config('platform.directory_moderation'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:3000'],
            'city' => ['required', 'string', 'max:120'],
            'state' => ['required', 'string', 'size:2'],
            'neighborhood' => ['nullable', 'string', 'max:120'],
            'types' => ['array', 'max:8'],
            'types.*' => ['integer', Rule::exists('massage_types', 'id')],
        ], [], ['title' => 'título', 'city' => 'cidade', 'state' => 'UF', 'neighborhood' => 'bairro', 'types' => 'tipos']);

        $data['types'] = array_values(array_map('intval', $data['types'] ?? []));
        $this->listings->save($this->listings->forTenant($this->current->getOrFail()), $data);

        return back()->with('success', 'Anúncio salvo.');
    }

    public function cover(Request $request): RedirectResponse
    {
        $this->listings->setCover($this->listing(), $this->image($request));

        return back()->with('success', 'Capa enviada.');
    }

    public function addPhoto(Request $request): RedirectResponse
    {
        $this->listings->addPhoto($this->listing(), $this->image($request));

        return back()->with('success', 'Foto adicionada.');
    }

    public function removePhoto(int $index): RedirectResponse
    {
        $this->listings->removePhoto($this->listing(), $index);

        return back()->with('success', 'Foto removida.');
    }

    public function publish(): RedirectResponse
    {
        $this->listings->publish($this->listing());

        return back()->with('success', config('platform.directory_moderation')
            ? 'Anúncio enviado para análise da agência.'
            : 'Anúncio publicado.');
    }

    public function unpublish(): RedirectResponse
    {
        $this->listings->unpublish($this->listing());

        return back()->with('success', 'Anúncio despublicado.');
    }

    private function listing(): DirectoryListing
    {
        return $this->listings->forTenant($this->current->getOrFail());
    }

    private function image(Request $request): UploadedFile
    {
        $request->validate(['file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.PublicMedia::IMAGE_MAX_KB]], [], ['file' => 'foto']);
        $file = $request->file('file');
        abort_if($file === null || is_array($file), 422);

        return $file;
    }
}
