<?php

namespace App\Domains\Links;

use App\Enums\LinkButtonType;
use App\Models\LinkButton;
use App\Models\LinkPage;
use App\Models\Tenant;
use App\Support\Phone;
use Illuminate\Support\Collection;

/**
 * Link na bio da profissional (escopo T13).
 *
 * Os botões pré-definidos são criados na primeira visita ao editor e só
 * aparecem com o módulo ativo e um destino válido. Cada botão visível
 * aponta para um link curto da rede, que conta os cliques.
 */
final class LinkBio
{
    public function __construct(private readonly ShortLinks $shortLinks) {}

    public function page(Tenant $tenant): LinkPage
    {
        return LinkPage::query()->firstOrCreate([]);
    }

    /**
     * Todos os botões, na ordem, criando os pré-definidos que faltam.
     *
     * @return Collection<int, LinkButton>
     */
    public function buttons(Tenant $tenant): Collection
    {
        $existing = LinkButton::query()->get();
        $have = $existing->map(fn (LinkButton $b): string => $b->type->value)->all();
        $position = (int) $existing->max('position');

        foreach (LinkButtonType::predefined() as $type) {
            if (! in_array($type->value, $have, true)) {
                $existing->push(LinkButton::query()->create([
                    'type' => $type,
                    'label' => $type->defaultLabel(),
                    'position' => ++$position,
                    // Instagram depende do @ da profissional; os outros nascem ligados.
                    'is_active' => $type !== LinkButtonType::Instagram,
                ]));
            }
        }

        return $existing->sortBy('position')->values();
    }

    /**
     * Botões que a página mostra, já com o link curto.
     *
     * @return list<array{label: string, icon: string, url: string, type: string}>
     */
    public function visibleButtons(Tenant $tenant): array
    {
        $page = $this->page($tenant);
        $visible = [];

        foreach ($this->buttons($tenant) as $button) {
            if (! $button->is_active || ! $this->available($tenant, $button)) {
                continue;
            }

            $target = $this->targetUrl($tenant, $page, $button);
            if ($target === null) {
                continue;
            }

            $short = $this->shortLinks->forTenant($tenant, 'btn-'.$button->id, $target, $button->type->slugHint());
            if ($button->short_link_id !== $short->id) {
                $button->forceFill(['short_link_id' => $short->id])->save();
            }

            $visible[] = [
                'label' => $button->label,
                'icon' => $button->type->icon(),
                'url' => $short->url(),
                'type' => $button->type->value,
            ];
        }

        return $visible;
    }

    /** Link curto da própria página, para colocar na bio do Instagram. */
    public function pageShortUrl(Tenant $tenant): string
    {
        return $this->shortLinks->forTenant($tenant, 'page', $tenant->url('/l'))->url();
    }

    public function available(Tenant $tenant, LinkButton $button): bool
    {
        $module = $button->type->module();

        return $module === null || $tenant->hasModule($module);
    }

    public function targetUrl(Tenant $tenant, LinkPage $page, LinkButton $button): ?string
    {
        return match ($button->type) {
            LinkButtonType::Booking => $tenant->url('/agendar'),
            LinkButtonType::WhatsApp => ($wa = Phone::whatsapp($tenant->whatsapp)) !== null ? 'https://wa.me/'.$wa : null,
            LinkButtonType::Instagram => ($handle = $page->profileValue('instagram')) !== null ? 'https://instagram.com/'.ltrim($handle, '@') : null,
            LinkButtonType::Site => $tenant->url('/'),
            LinkButtonType::Packages => $tenant->url('/pacotes'),
            LinkButtonType::Vault => $tenant->url('/packs'),
            LinkButtonType::Vip => $tenant->url('/vip'),
            LinkButtonType::Video => $tenant->url('/video'),
            LinkButtonType::Custom => $button->url,
        };
    }
}
