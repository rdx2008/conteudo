<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\Module;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Response;

/**
 * sitemap.xml do site da profissional (escopo T17, SEO básico), com as
 * páginas públicas dos módulos que ela tem.
 */
final class SitemapController extends Controller
{
    public function __invoke(CurrentTenant $current): Response
    {
        $tenant = $current->getOrFail();

        $paths = array_filter([
            '/',
            $tenant->hasModule(Module::Scheduling) ? '/agendar' : null,
            $tenant->hasModule(Module::Packages) ? '/pacotes' : null,
            $tenant->hasModule(Module::Vip) ? '/vip' : null,
            $tenant->hasModule(Module::Streaming) ? '/video' : null,
            $tenant->hasModule(Module::Bio) ? '/l' : null,
        ]);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($paths as $path) {
            $xml .= '  <url><loc>'.e($tenant->url($path)).'</loc></url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
