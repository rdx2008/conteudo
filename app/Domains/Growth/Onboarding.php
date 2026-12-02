<?php

namespace App\Domains\Growth;

use App\Domains\Site\SiteTemplates;
use App\Enums\ListingStatus;
use App\Enums\Module;
use App\Models\DirectoryListing;
use App\Models\LinkButton;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantPaymentSettings;
use App\Models\WhatsAppInstance;
use App\Models\WorkingHour;

/**
 * "Primeiros passos": o que falta para o perfil da profissional estar
 * completo, com pontuação. Só entram os passos dos módulos que o plano
 * dela tem, e roda no contexto do tenant (CurrentTenant).
 */
final class Onboarding
{
    public function __construct(private readonly SiteTemplates $site) {}

    /**
     * @return array{steps: list<array{key: string, label: string, hint: string, href: string, done: bool, weight: int}>, done: int, total: int, score: int, next: list<array{key: string, label: string, hint: string, href: string}>}
     */
    public function for(Tenant $tenant): array
    {
        $steps = [];
        $add = function (string $key, string $label, string $hint, string $href, bool $done, int $weight = 1) use (&$steps): void {
            $steps[] = compact('key', 'label', 'hint', 'href', 'done', 'weight');
        };

        if ($tenant->hasModule(Module::Scheduling)) {
            $add('services', 'Cadastre seus serviços', 'Nome, duração e valor de cada atendimento.', '/painel/servicos', Service::query()->where('is_active', true)->exists(), 2);
            $add('hours', 'Defina seus horários de atendimento', 'Sem horários, ninguém consegue agendar.', '/painel/horarios', WorkingHour::query()->exists(), 2);
        }

        $instance = WhatsAppInstance::query()->first();
        $add('whatsapp', 'Conecte o seu WhatsApp', 'Os avisos e lembretes saem pelo seu número.', '/painel/whatsapp', $instance?->isConnected() === true);

        $payments = TenantPaymentSettings::query()->first();
        $add('payments', 'Configure os recebimentos', 'Cole a sua chave Asaas para receber Pix e cartão direto.', '/painel/pagamentos', $payments?->validated_at !== null);

        $add('site', 'Personalize o seu site', 'Título, fotos e textos da sua página.', '/painel/site', $this->site->saved($tenant) !== []);

        if ($tenant->hasModule(Module::Bio)) {
            $add('bio', 'Monte o seu link na bio', 'Uma página com os seus botões para o Instagram.', '/painel/links', LinkButton::query()->exists());
        }

        if ($tenant->hasModule(Module::Directory)) {
            $listing = DirectoryListing::query()->first();
            $add('listing', 'Publique o anúncio no diretório', 'Cidade, foto de capa e descrição.', '/painel/anuncio', $listing?->status === ListingStatus::Published, 2);
            $add('photos', 'Envie pelo menos 4 fotos', 'Capa e galeria: perfis com mais fotos recebem mais contatos.', '/painel/anuncio', $listing !== null && $listing->cover_path !== null && count($listing->photos ?? []) >= 3);
            $add('verified', 'Verifique o seu perfil', 'O selo de verificada aumenta a confiança de quem visita.', '/painel/anuncio', $listing?->isVerified() === true);
        }

        $weights = array_sum(array_column($steps, 'weight'));
        $earned = array_sum(array_map(fn (array $s): int => $s['done'] ? $s['weight'] : 0, $steps));
        $pending = array_values(array_filter($steps, fn (array $s): bool => ! $s['done']));

        return [
            'steps' => $steps,
            'done' => count($steps) - count($pending),
            'total' => count($steps),
            'score' => $weights > 0 ? (int) round($earned / $weights * 100) : 100,
            'next' => array_map(fn (array $s): array => ['key' => $s['key'], 'label' => $s['label'], 'hint' => $s['hint'], 'href' => $s['href']], array_slice($pending, 0, 3)),
        ];
    }
}
