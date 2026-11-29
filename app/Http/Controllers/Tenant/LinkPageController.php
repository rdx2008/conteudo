<?php

namespace App\Http\Controllers\Tenant;

use App\Domains\Links\LinkBio;
use App\Domains\Site\SiteTemplates;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\View\View;

/** Página pública de link na bio: /l (escopo T13). */
final class LinkPageController extends Controller
{
    public function __invoke(CurrentTenant $current, LinkBio $bio, SiteTemplates $templates): View
    {
        $tenant = $current->getOrFail();
        $page = $bio->page($tenant);
        $page->incrementQuietly('visits');

        $site = $templates->content($tenant);

        return view('tenant.links', [
            'tenant' => $tenant,
            'page' => $page,
            'buttons' => $bio->visibleButtons($tenant),
            'name' => $page->profileValue('name') ?? $tenant->name,
            'bio' => $page->profileValue('bio'),
            'photo' => $page->profileValue('photo') ?? $site['logo'],
            'heroImage' => (string) $site['hero_image'],
            'accent' => $page->styleValue('accent', '#d4af37'),
            'shape' => $page->styleValue('shape', 'pill'),
            'background' => $page->styleValue('background', 'noir'),
        ]);
    }
}
