<?php

use App\Domains\Directory\DirectoryListings;
use App\Domains\Links\ShortLinks;
use App\Domains\Site\SiteTemplates;
use App\Enums\Module;
use App\Jobs\RecordShortLinkClick;
use App\Models\LinkButton;
use App\Models\LinkPage;
use App\Models\Package;
use App\Models\Plan;
use App\Models\Service;
use App\Models\ShortLink;
use App\Support\Tenancy\CurrentTenant;
use Database\Factories\TenantFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Fase 7: site público editável (T17), link na bio (T13) e encurtador (P10).
*/

beforeEach(function () {
    $this->plan = Plan::factory()->withModules([Module::Scheduling, Module::Bio, Module::Packages, Module::Vip])->create();
    $this->tenant = TenantFactory::provisioned(plan: $this->plan, slug: 'ana');
    $this->tenant->forceFill(['whatsapp' => '11999990000'])->save();
    app(CurrentTenant::class)->set($this->tenant);

    Service::query()->create(['name' => 'Relaxante', 'price_cents' => 18000, 'duration_minutes' => 60, 'is_active' => true]);
    Package::query()->create(['name' => 'Imersão', 'credits' => 3, 'price_cents' => 95000, 'validity_days' => 90, 'is_active' => true]);
});

/* ── Site ─────────────────────────────────────────────── */

it('abre o site premium com os textos padrão, serviços e pacotes', function () {
    $this->get(tenantUrl($this->tenant))
        ->assertOk()
        ->assertSee('Desperte seus')
        ->assertSee('Sentidos')
        ->assertSee('Meus serviços')
        ->assertSee('Relaxante')
        ->assertSee('Imersão')
        ->assertSee('Experiência Personalizada')
        ->assertSee('https://wa.me/5511999990000', false);
});

it('salva textos, modelo e a ordem das seções pelo painel', function () {
    $this->actingAs($this->tenant->owner)
        ->put(tenantUrl($this->tenant, 'painel/site'), [
            'template' => 'premium',
            'texts' => ['hero_title' => 'Permita-se', 'hero_highlight' => 'Sentir', 'seo_title' => 'Ana · Massagem em Moema'],
            'sections' => [
                ['key' => 'packages', 'visible' => true],
                ['key' => 'about', 'visible' => true],
                ['key' => 'services', 'visible' => false],
                ['key' => 'quote', 'visible' => true],
                ['key' => 'exclusive', 'visible' => true],
                ['key' => 'booking', 'visible' => true],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $html = $this->get(tenantUrl($this->tenant))->assertOk()->getContent();

    expect($html)->toContain('Permita-se')
        ->toContain('<title>Ana · Massagem em Moema</title>')
        ->not->toContain('Meus serviços')
        ->and(strpos($html, 'id="experiencias"'))->toBeLessThan(strpos($html, 'id="sobre"'));
});

it('volta ao texto padrão quando o campo fica vazio', function () {
    app(SiteTemplates::class)->save($this->tenant, ['hero_title' => 'Antigo']);

    $this->actingAs($this->tenant->owner)->put(tenantUrl($this->tenant, 'painel/site'), [
        'template' => 'premium',
        'texts' => ['hero_title' => ''],
        'sections' => [['key' => 'about', 'visible' => true]],
    ]);

    $this->get(tenantUrl($this->tenant))->assertSee('Desperte seus')->assertDontSee('Antigo');
});

it('troca para o modelo simples', function () {
    app(SiteTemplates::class)->save($this->tenant, ['template' => 'simples']);

    $this->get(tenantUrl($this->tenant))->assertOk()->assertSee('Relaxante')->assertDontSee('Desperte seus');
});

it('envia a foto da capa em WebP e volta ao padrão ao remover', function () {
    Storage::fake('public');

    $this->actingAs($this->tenant->owner)
        ->post(tenantUrl($this->tenant, 'painel/site/midia/hero_image'), ['file' => UploadedFile::fake()->image('capa.jpg', 2400, 1200)])
        ->assertSessionHas('success');

    $url = app(SiteTemplates::class)->saved($this->tenant->refresh())['hero_image'];
    $path = str($url)->after('/storage/')->toString();

    expect($path)->toStartWith('sites/'.$this->tenant->id.'/')->toEndWith('.webp');
    Storage::disk('public')->assertExists($path);
    expect(getimagesizefromstring(Storage::disk('public')->get($path))[0])->toBe(1920);

    $this->actingAs($this->tenant->owner)->delete(tenantUrl($this->tenant, 'painel/site/midia/hero_image'));

    Storage::disk('public')->assertMissing($path);
    $this->get(tenantUrl($this->tenant))->assertSee('/site-assets/casal-vermelho.webp', false);
});

it('recusa arquivo que não é imagem e campo de mídia desconhecido', function () {
    Storage::fake('public');

    $this->actingAs($this->tenant->owner)
        ->post(tenantUrl($this->tenant, 'painel/site/midia/logo'), ['file' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php')])
        ->assertSessionHasErrors('file');

    $this->actingAs($this->tenant->owner)
        ->post(tenantUrl($this->tenant, 'painel/site/midia/qualquer'), ['file' => UploadedFile::fake()->image('a.jpg')])
        ->assertNotFound();
});

it('publica o sitemap com as páginas dos módulos ativos', function () {
    $this->get(tenantUrl($this->tenant, 'sitemap.xml'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('/agendar')
        ->assertSee('/pacotes')
        ->assertSee('/vip')
        ->assertDontSee('/packs');
});

/* ── Link na bio e encurtador ─────────────────────────── */

it('mostra a bio só com os botões dos módulos ativos, em links curtos', function () {
    $html = $this->get(tenantUrl($this->tenant, 'l'))->assertOk()->getContent();

    expect($html)->toContain('Agendar horário')
        ->toContain('Falar no WhatsApp')
        ->toContain('Pacotes de horas')
        ->toContain('Clube VIP')
        ->not->toContain('Packs exclusivos')   // sem módulo vault
        ->not->toContain('Vídeo chamada')      // sem módulo streaming
        ->not->toContain('Instagram')          // sem @ cadastrado
        ->toContain('/ana-agendar')
        ->toContain('/ana-whatsapp');

    expect(LinkPage::query()->sole()->visits)->toBe(1)
        ->and(ShortLink::query()->where('slug', 'ana-whatsapp')->value('target_url'))->toBe('https://wa.me/5511999990000');
});

it('redireciona o link curto e conta o clique em fila', function () {
    Queue::fake();
    $this->get(tenantUrl($this->tenant, 'l'));
    $link = ShortLink::query()->where('slug', 'ana-agendar')->sole();

    $this->get(hostUrl('shortener', 'ana-agendar'))
        ->assertRedirect($this->tenant->url('/agendar'));

    Queue::assertPushed(RecordShortLinkClick::class, fn (RecordShortLinkClick $job) => $job->shortLinkId === $link->id);

    (new RecordShortLinkClick($link->id))->handle();
    expect($link->refresh()->clicks)->toBe(1);
});

it('manda slug inexistente e a raiz do encurtador para o site da plataforma', function () {
    config(['platform.shortener_fallback' => 'https://plataforma.exemplo/']);

    $this->get(hostUrl('shortener', 'nao-existe'))->assertRedirect('https://plataforma.exemplo/');
    $this->get(hostUrl('shortener'))->assertRedirect('https://plataforma.exemplo/');
});

it('o link curto da página não muda quando o destino muda', function () {
    $links = app(ShortLinks::class);
    $first = $links->forTenant($this->tenant, 'page', 'https://a.exemplo/l');
    $second = $links->forTenant($this->tenant, 'page', 'https://b.exemplo/l');

    expect($second->id)->toBe($first->id)
        ->and($second->slug)->toBe('ana')
        ->and($second->target_url)->toBe('https://b.exemplo/l');
});

it('aceita no máximo dois botões livres e zera a contagem', function () {
    $owner = $this->tenant->owner;
    $url = tenantUrl($this->tenant, 'painel/links/botoes');

    $this->actingAs($owner)->post($url, ['label' => 'Ruim', 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');
    $this->actingAs($owner)->post($url, ['label' => 'Spotify', 'url' => 'https://open.spotify.com/x'])->assertSessionHas('success');
    $this->actingAs($owner)->post($url, ['label' => 'Blog', 'url' => 'https://blog.exemplo'])->assertSessionHas('success');
    $this->actingAs($owner)->post($url, ['label' => 'Outro', 'url' => 'https://outro.exemplo'])->assertSessionHas('error');

    $this->get(tenantUrl($this->tenant, 'l'))->assertSee('Spotify');
    ShortLink::query()->where('tenant_id', $this->tenant->id)->update(['clicks' => 7]);

    $this->actingAs($owner)->post(tenantUrl($this->tenant, 'painel/links/zerar'))->assertSessionHas('success');

    expect(ShortLink::query()->where('tenant_id', $this->tenant->id)->sum('clicks'))->toBe(0)
        ->and(LinkPage::query()->sole()->visits)->toBe(0);
});

it('salva o estilo da bio e recusa cor fora do formato', function () {
    $this->actingAs($this->tenant->owner)
        ->put(tenantUrl($this->tenant, 'painel/links'), ['accent' => 'red;}body{', 'shape' => 'pill', 'background' => 'noir'])
        ->assertSessionHasErrors('accent');

    $this->actingAs($this->tenant->owner)
        ->put(tenantUrl($this->tenant, 'painel/links'), ['name' => 'Ana', 'instagram' => '@ana.terapias', 'accent' => '#C9667F', 'shape' => 'square', 'background' => 'wine'])
        ->assertSessionHas('success');

    $this->get(tenantUrl($this->tenant, 'l')); // cria os botões pré-definidos
    $this->actingAs($this->tenant->owner)->put(tenantUrl($this->tenant, 'painel/links/botoes/'.LinkButton::query()->where('type', 'instagram')->value('id')), [
        'label' => 'Instagram', 'is_active' => true,
    ]);

    $this->get(tenantUrl($this->tenant, 'l'))
        ->assertSee('--accent: #c9667f', false)
        ->assertSee('is-wine', false)
        ->assertSee('Instagram');

    expect(ShortLink::query()->where('slug', 'ana-instagram')->value('target_url'))->toBe('https://instagram.com/ana.terapias');
});

it('não deixa uma profissional mexer no botão de outra', function () {
    $this->get(tenantUrl($this->tenant, 'l'));
    $button = LinkButton::query()->firstOrFail();

    $other = TenantFactory::provisioned(plan: $this->plan, slug: 'bia');

    $this->actingAs($other->owner)
        ->put(tenantUrl($other, 'painel/links/botoes/'.$button->id), ['label' => 'Hack', 'is_active' => true])
        ->assertNotFound();
});

it('abre o editor da bio e do site no painel', function () {
    $this->actingAs($this->tenant->owner)
        ->get(tenantUrl($this->tenant, 'painel/links'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Painel/Links/Index')->has('buttons', 8));

    $this->actingAs($this->tenant->owner)
        ->get(tenantUrl($this->tenant, 'painel/site'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Painel/Site/Index')->where('template', 'premium')->has('sections', 7));
});

it('mostra os planos na home da plataforma', function () {
    $this->get(hostUrl('platform'))->assertOk()->assertSee($this->plan->name)->assertSee('Quero ser profissional');
});

it('mostra a galeria com as fotos do anúncio, logo depois do Sobre', function () {
    $listing = app(DirectoryListings::class)->forTenant($this->tenant);
    $listing->forceFill(['cover_path' => 'anuncios/1/capa.webp', 'photos' => ['anuncios/1/a.webp', 'anuncios/1/b.webp']])->save();

    $html = $this->get(tenantUrl($this->tenant))->assertOk()
        ->assertSee('id="galeria"', false)
        ->assertSee('anuncios/1/capa.webp')
        ->assertSee('/ 03', false)
        ->getContent();

    expect(strpos($html, 'id="sobre"'))->toBeLessThan(strpos($html, 'id="galeria"'));
});

it('sem pelo menos 3 fotos no anúncio, a galeria não aparece', function () {
    $listing = app(DirectoryListings::class)->forTenant($this->tenant);
    $listing->forceFill(['cover_path' => 'anuncios/1/capa.webp', 'photos' => ['anuncios/1/a.webp']])->save();

    $this->get(tenantUrl($this->tenant))->assertOk()->assertDontSee('id="galeria"', false);
});

it('quem salvou a ordem antes da galeria ganha ela depois do Sobre', function () {
    app(SiteTemplates::class)->save($this->tenant, ['sections' => ['packages', 'about', 'services', 'quote', 'exclusive', 'booking']]);

    expect(array_slice(app(SiteTemplates::class)->sections($this->tenant->fresh()), 0, 3))->toBe(['packages', 'about', 'gallery']);
});
