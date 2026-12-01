<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Directory\DirectoryListings;
use App\Domains\Site\PublicMedia;
use App\Http\Controllers\Controller;
use App\Models\DirectoryListing;
use App\Models\DirectoryReview;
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
                'tagline' => $listing->tagline ?? '',
                'prices' => array_map(fn (array $p): array => ['label' => $p['label'], 'price' => number_format($p['cents'] / 100, 2, ',', '')], $listing->prices ?? []),
                'specs' => $listing->specs ?? [],
                'serviceLocations' => $listing->service_locations ?? [],
                'paymentMethods' => $listing->payment_methods ?? [],
                'videos' => $listing->videoUrls(),
                'verified' => $listing->isVerified(),
                'availableUntil' => $listing->isAvailableNow() ? $listing->available_until?->timezone($this->current->getOrFail()->timezone)->format('H:i') : null,
                'whatsappClicks' => $listing->whatsapp_clicks,
                'rating' => $listing->rating(),
                'ratingCount' => $listing->rating_count,
                'servicePrices' => $listing->prices === null ? $this->listings->priceTable($listing) : [],
            ],
            'reviews' => $listing->reviews()->latest()->limit(20)->get()->map(fn (DirectoryReview $r): array => [
                'id' => $r->id,
                'author' => $r->author_name,
                'rating' => $r->rating,
                'comment' => $r->comment,
                'status' => $r->statusLabel(),
                'approved' => $r->status === DirectoryReview::APPROVED,
                'date' => $r->created_at->format('d/m/Y'),
            ])->all(),
            'locations' => DirectoryListing::LOCATIONS,
            'payments' => DirectoryListing::PAYMENTS,
            'maxVideos' => DirectoryListing::MAX_VIDEOS,
            'maxPrices' => DirectoryListing::MAX_PRICES,
            'maxSpecs' => DirectoryListing::MAX_SPECS,
            'availableHours' => DirectoryListing::AVAILABLE_HOURS,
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
            'tagline' => ['nullable', 'string', 'max:160'],
            'prices' => ['array', 'max:'.DirectoryListing::MAX_PRICES],
            'prices.*.label' => ['required', 'string', 'max:60'],
            'prices.*.price' => ['required', 'regex:/^\d{1,5}([.,]\d{1,2})?$/'],
            'specs' => ['array', 'max:'.DirectoryListing::MAX_SPECS],
            'specs.*.label' => ['required', 'string', 'max:40'],
            'specs.*.value' => ['required', 'string', 'max:60'],
            'service_locations' => ['array'],
            'service_locations.*' => ['string', Rule::in(array_keys(DirectoryListing::LOCATIONS))],
            'payment_methods' => ['array'],
            'payment_methods.*' => ['string', Rule::in(array_keys(DirectoryListing::PAYMENTS))],
        ], [], [
            'title' => 'título', 'city' => 'cidade', 'state' => 'UF', 'neighborhood' => 'bairro', 'types' => 'tipos',
            'tagline' => 'chamada', 'prices.*.label' => 'descrição do valor', 'prices.*.price' => 'valor',
            'specs.*.label' => 'característica', 'specs.*.value' => 'valor da característica',
        ]);

        $data['types'] = array_values(array_map('intval', $data['types'] ?? []));
        $data['prices'] = array_values(array_map(fn (array $p): array => [
            'label' => trim((string) $p['label']),
            'cents' => (int) round(((float) str_replace(',', '.', (string) $p['price'])) * 100),
        ], $data['prices'] ?? []));
        $data['specs'] = array_values(array_map(fn (array $p): array => [
            'label' => trim((string) $p['label']),
            'value' => trim((string) $p['value']),
        ], $data['specs'] ?? []));
        $data['service_locations'] = array_values($data['service_locations'] ?? []);
        $data['payment_methods'] = array_values($data['payment_methods'] ?? []);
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

    public function addVideo(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimetypes:video/mp4,video/webm,video/quicktime', 'max:'.PublicMedia::VIDEO_MAX_KB]], [], ['file' => 'vídeo']);
        $file = $request->file('file');
        abort_if($file === null || is_array($file), 422);

        $this->listings->addVideo($this->listing(), $file);

        return back()->with('success', 'Vídeo adicionado.');
    }

    public function removeVideo(int $index): RedirectResponse
    {
        $this->listings->removeVideo($this->listing(), $index);

        return back()->with('success', 'Vídeo removido.');
    }

    public function available(Request $request): RedirectResponse
    {
        $on = $request->boolean('on');
        $this->listings->setAvailable($this->listing(), $on);

        return back()->with('success', $on
            ? sprintf('Você aparece como disponível pelas próximas %d horas.', DirectoryListing::AVAILABLE_HOURS)
            : 'Disponibilidade encerrada.');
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
