<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useTheme } from '../composables/useTheme';
import { ACCENTS, useAccent } from '../composables/useAccent';
import Icon from '../components/painel/Icon.vue';

/*
| Casca do painel no visual do template Jobick: menu lateral com o cartão
| da profissional, cabeçalho com busca rápida, tema, cor de destaque e
| sino de pendências. A API não mudou: title, slot "actions" e o conteúdo.
*/
defineProps({
    title: { type: String, default: '' },
});

const page = usePage();
const { theme, toggleTheme } = useTheme();
const { accent, setAccent } = useAccent();

const tenant = computed(() => page.props.tenant);
const user = computed(() => page.props.auth?.user);
const modules = computed(() => page.props.modules ?? []);
const awaiting = computed(() => page.props.painelAlerts?.awaiting ?? 0);
const impersonatedBy = computed(() => page.props.impersonatedBy);
const currentPath = computed(() => page.url.split('?')[0]);

// Instalar o painel como aplicativo. Android/Chrome: convite do navegador.
// iPhone: não tem convite, então mostra o passo a passo do Safari.
const installPrompt = ref(null);
const iosHelp = ref(false);
const standalone = ref(false);
const isIos = ref(false);
const canInstall = computed(() => !standalone.value && (installPrompt.value !== null || isIos.value));

function onPwaReady() {
    installPrompt.value = window.__pwaPrompt ?? null;
}

async function installApp() {
    if (installPrompt.value) {
        installPrompt.value.prompt();
        await installPrompt.value.userChoice.catch(() => null);
        installPrompt.value = null;
        window.__pwaPrompt = null;
        return;
    }
    iosHelp.value = !iosHelp.value;
}

onMounted(() => {
    standalone.value = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    isIos.value = /iphone|ipad|ipod/i.test(window.navigator.userAgent);
    onPwaReady();
    window.addEventListener('pwa-ready', onPwaReady);
    window.addEventListener('appinstalled', () => (installPrompt.value = null));
});
onBeforeUnmount(() => window.removeEventListener('pwa-ready', onPwaReady));

const initials = computed(() =>
    (tenant.value?.name ?? user.value?.name ?? '?')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0].toUpperCase())
        .join(''),
);

/*
| Menu em três grupos: a agenda (módulo base), os outros módulos, cada um
| com o seu cadeado, e a conta, sempre liberada (é por ela que a conta
| suspensa volta).
*/
const groups = computed(() => {
    const scheduling = modules.value.find((m) => m.slug === 'scheduling');
    const active = scheduling?.active ?? false;

    return [
        {
            label: 'Agenda',
            items: [
                { key: 'agenda', label: 'Agenda', url: '/painel/agenda', active },
                { key: 'clientes', label: 'Clientes', url: '/painel/clientes', active },
                { key: 'espera', label: 'Lista de espera', url: '/painel/lista-de-espera', active },
                { key: 'servicos', label: 'Serviços', url: '/painel/servicos', active },
                { key: 'horarios', label: 'Horários', url: '/painel/horarios', active },
                { key: 'pagamentos', label: 'Pagamentos', url: '/painel/pagamentos', active },
                { key: 'relatorios', label: 'Relatórios', url: '/painel/relatorios', active },
                { key: 'whatsapp', label: 'WhatsApp', url: '/painel/whatsapp', active },
                { key: 'campanhas', label: 'Campanhas', url: '/painel/campanhas', active },
                { key: 'site', label: 'Meu site', url: '/painel/site', active },
                { key: 'dominio', label: 'Domínio', url: '/painel/dominio', active },
            ],
        },
        {
            label: 'Módulos',
            items: modules.value
                .filter((m) => m.slug !== 'scheduling')
                .map((m) => ({ key: m.slug, label: m.label, url: m.url, active: m.active })),
        },
        {
            label: 'Conta',
            items: [
                { key: 'seguranca', label: 'Segurança', url: '/painel/seguranca', active: true },
                { key: 'assinatura', label: 'Assinatura', url: '/painel/assinatura', active: true },
            ],
        },
    ];
});

const allItems = computed(() => [
    { key: 'dashboard', label: 'Visão geral', url: '/painel', active: true },
    ...groups.value.flatMap((g) => g.items),
]);

function isCurrent(url) {
    try {
        const path = new URL(url, window.location.origin).pathname;
        if (path === '/painel') return currentPath.value === '/painel';
        return currentPath.value === path || currentPath.value.startsWith(path + '/');
    } catch {
        return false;
    }
}

/* ── Menu recolhido (desktop) e gaveta (celular) ───────── */
const mini = ref(false);
const drawer = ref(false);

onMounted(() => {
    try {
        mini.value = localStorage.getItem('mbp_nav_mini') === '1';
    } catch {
        // sem localStorage: menu aberto
    }
});

function toggleMenu() {
    if (window.matchMedia('(min-width: 1024px)').matches) {
        mini.value = !mini.value;
        try {
            localStorage.setItem('mbp_nav_mini', mini.value ? '1' : '0');
        } catch {
            // ignora
        }
    } else {
        drawer.value = !drawer.value;
    }
}

watch(() => page.url, () => (drawer.value = false));

/* ── Busca rápida de páginas ───────────────────────────── */
const query = ref('');
const searchOpen = ref(false);
const results = computed(() => {
    const q = query.value.trim().toLowerCase();
    if (!q) return [];
    return allItems.value.filter((i) => i.label.toLowerCase().includes(q)).slice(0, 6);
});

function goFirst() {
    if (results.value[0]) {
        router.visit(results.value[0].url);
        query.value = '';
        searchOpen.value = false;
    }
}

/* ── Menus suspensos ───────────────────────────────────── */
const openMenu = ref(null); // 'profile' | 'user' | 'accent'

function toggle(name) {
    openMenu.value = openMenu.value === name ? null : name;
}

function onDocClick(event) {
    if (!event.target.closest('[data-popover]')) {
        openMenu.value = null;
        searchOpen.value = false;
    }
}

onMounted(() => document.addEventListener('click', onDocClick));
onBeforeUnmount(() => document.removeEventListener('click', onDocClick));

function logout() {
    router.post('/sair');
}

function leaveImpersonation() {
    router.post('/painel/sair-do-modo-admin');
}

// Mensagens de retorno: sucesso, erro e regra de negócio violada.
const flash = computed(() => ({
    success: page.props.flash?.success,
    error: page.props.flash?.error || page.props.errors?.booking,
}));
const dismissed = ref(false);
watch(() => page.url + JSON.stringify(flash.value), () => (dismissed.value = false));

const year = new Date().getFullYear();
</script>

<template>
    <div class="painel min-h-screen bg-surface text-ink">
        <!-- Fundo da gaveta (celular) -->
        <div v-if="drawer" class="fixed inset-0 z-30 bg-black/50 lg:hidden" @click="drawer = false" />

        <!-- ── Menu lateral ─────────────────────────────── -->
        <aside
            class="fixed inset-y-0 left-0 z-40 flex flex-col bg-surface-raised shadow-[0_0.3rem_1.25rem_rgba(82,63,105,0.06)] transition-all duration-200"
            :class="[mini ? 'lg:w-[88px]' : 'lg:w-[260px]', drawer ? 'w-[260px] translate-x-0' : 'w-[260px] -translate-x-full lg:translate-x-0']"
            aria-label="Navegação do painel"
        >
            <!-- Marca -->
            <div class="flex h-[72px] shrink-0 items-center gap-3 px-6" :class="mini ? 'lg:justify-center lg:px-0' : ''">
                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-accent text-sm font-bold text-accent-ink">{{ initials }}</span>
                <div class="min-w-0" :class="mini ? 'lg:hidden' : ''">
                    <p class="truncate text-lg font-semibold leading-tight">{{ tenant?.name }}</p>
                    <p class="text-[11px] text-ink-muted">Painel da profissional</p>
                </div>
            </div>

            <!-- Cartão da profissional -->
            <div class="relative px-5 pb-3" :class="mini ? 'lg:hidden' : ''" data-popover>
                <button
                    type="button"
                    class="flex w-full items-center gap-3 rounded-xl bg-surface px-3 py-2.5 text-left"
                    :aria-expanded="openMenu === 'profile'"
                    @click="toggle('profile')"
                >
                    <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-accent/15 text-xs font-bold text-accent">{{ initials }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold">{{ user?.name }}</span>
                        <span class="block truncate text-[11px] text-ink-muted">{{ tenant?.plan ? `Plano ${tenant.plan}` : tenant?.statusLabel }}</span>
                    </span>
                    <Icon name="chevron" :size="16" class="text-ink-muted" />
                </button>
                <div v-if="openMenu === 'profile'" class="absolute inset-x-5 top-full z-10 mt-1 overflow-hidden rounded-xl bg-surface-raised py-1 text-sm shadow-xl ring-1 ring-line">
                    <a :href="tenant?.siteUrl" target="_blank" rel="noopener" class="flex items-center gap-2 px-4 py-2 hover:bg-surface"><Icon name="external" :size="16" />Ver meu site</a>
                    <Link href="/painel/assinatura" class="flex items-center gap-2 px-4 py-2 hover:bg-surface"><Icon name="assinatura" :size="16" />Assinatura</Link>
                    <button type="button" class="flex w-full items-center gap-2 px-4 py-2 text-left text-danger hover:bg-surface" @click="logout"><Icon name="logout" :size="16" />Sair</button>
                </div>
            </div>

            <!-- Itens -->
            <nav class="pn-scroll flex-1 overflow-y-auto pb-6 pt-2">
                <Link
                    href="/painel"
                    class="group relative mb-1 flex items-center gap-3.5 py-2.5 pl-8 pr-6 text-[14px] font-medium transition"
                    :class="[isCurrent('/painel') ? 'bg-accent/10 text-accent' : 'text-ink-muted hover:text-accent', mini ? 'lg:justify-center lg:px-0' : '']"
                    :title="mini ? 'Visão geral' : undefined"
                >
                    <span v-if="isCurrent('/painel')" class="absolute inset-y-0 right-0 w-1 rounded-l bg-accent" />
                    <Icon name="dashboard" />
                    <span :class="mini ? 'lg:hidden' : ''">Visão geral</span>
                </Link>

                <template v-for="group in groups" :key="group.label">
                    <p v-if="group.items.length" class="px-8 pb-1 pt-5 text-[11px] font-semibold uppercase tracking-widest text-ink-muted/70" :class="mini ? 'lg:hidden' : ''">
                        {{ group.label }}
                    </p>
                    <Link
                        v-for="item in group.items"
                        :key="item.key"
                        :href="item.url"
                        class="relative flex items-center gap-3.5 py-2.5 pl-8 pr-6 text-[14px] font-medium transition"
                        :class="[
                            isCurrent(item.url) ? 'bg-accent/10 text-accent' : item.active ? 'text-ink-muted hover:text-accent' : 'text-ink-muted/60 hover:text-accent',
                            mini ? 'lg:justify-center lg:px-0' : '',
                        ]"
                        :aria-current="isCurrent(item.url) ? 'page' : undefined"
                        :title="mini ? item.label : undefined"
                    >
                        <span v-if="isCurrent(item.url)" class="absolute inset-y-0 right-0 w-1 rounded-l bg-accent" />
                        <Icon :name="item.key" />
                        <span class="flex-1" :class="mini ? 'lg:hidden' : ''">{{ item.label }}</span>
                        <Icon v-if="!item.active" name="lock" :size="14" :class="mini ? 'lg:hidden' : ''" aria-label="Módulo não contratado" />
                    </Link>
                </template>
            </nav>

            <p class="shrink-0 border-t border-line px-6 py-4 text-[11px] text-ink-muted" :class="mini ? 'lg:hidden' : ''">
                © {{ year }} {{ tenant?.name }}
            </p>
        </aside>

        <!-- ── Cabeçalho ────────────────────────────────── -->
        <header
            class="sticky top-0 z-20 flex h-[72px] items-center gap-3 bg-surface-raised px-4 shadow-[0_0.3rem_1.25rem_rgba(82,63,105,0.04)] transition-all duration-200 sm:px-6"
            :class="mini ? 'lg:ml-[88px]' : 'lg:ml-[260px]'"
        >
            <button type="button" class="grid size-10 place-items-center rounded-lg text-ink hover:bg-surface" aria-label="Abrir ou recolher o menu" @click="toggleMenu">
                <Icon name="menu" :size="22" />
            </button>
            <p class="truncate text-lg font-semibold sm:text-xl">{{ title || 'Painel' }}</p>

            <!-- Busca rápida -->
            <div class="relative ml-4 hidden w-full max-w-[260px] md:block" data-popover>
                <label class="sr-only" for="painel-busca">Buscar página</label>
                <input
                    id="painel-busca"
                    v-model="query"
                    type="search"
                    placeholder="Buscar no painel"
                    autocomplete="off"
                    class="w-full rounded-lg border-0 bg-surface py-2.5 pl-4 pr-10 text-sm text-ink outline-none ring-accent/40 focus:ring-2"
                    @focus="searchOpen = true"
                    @keydown.enter.prevent="goFirst"
                    @keydown.esc="searchOpen = false"
                />
                <Icon name="search" :size="18" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-ink-muted" />
                <div v-if="searchOpen && results.length" class="absolute inset-x-0 top-full z-10 mt-1 overflow-hidden rounded-xl bg-surface-raised py-1 text-sm shadow-xl ring-1 ring-line">
                    <Link v-for="r in results" :key="r.key" :href="r.url" class="flex items-center gap-3 px-4 py-2 hover:bg-surface" @click="query = ''">
                        <Icon :name="r.key" :size="16" class="text-accent" />{{ r.label }}
                    </Link>
                </div>
            </div>

            <Link
                href="/painel/agenda"
                class="ml-1 hidden size-10 shrink-0 place-items-center rounded-lg bg-accent/10 text-accent hover:bg-accent hover:text-accent-ink sm:grid"
                title="Abrir a agenda"
                aria-label="Abrir a agenda"
            >
                <Icon name="plus" />
            </Link>

            <div class="ml-auto flex items-center gap-1 sm:gap-2">
                <div v-if="canInstall" class="relative">
                    <button
                        type="button"
                        class="flex h-10 items-center gap-1.5 rounded-lg bg-accent/10 px-3 text-sm font-semibold text-accent hover:bg-accent hover:text-accent-ink"
                        :aria-expanded="isIos && !installPrompt ? String(iosHelp) : undefined"
                        @click="installApp"
                    >
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="2.5" /><path d="M12 7.5v7m-3-3 3 3 3-3" /></svg>
                        <span class="hidden sm:inline">Instalar app</span>
                        <span class="sm:hidden">App</span>
                    </button>
                    <div v-if="iosHelp" class="absolute right-0 top-12 z-50 w-72 rounded-xl border border-line bg-surface-raised p-4 text-sm shadow-xl" role="dialog" aria-label="Instalar no iPhone">
                        <p class="font-semibold">Instalar no iPhone</p>
                        <ol class="mt-2 list-decimal space-y-1 pl-5 text-ink-muted">
                            <li>Abra o painel no <strong class="text-ink">Safari</strong>.</li>
                            <li>Toque em <strong class="text-ink">Compartilhar</strong> (o quadrado com a seta).</li>
                            <li>Escolha <strong class="text-ink">Adicionar à Tela de Início</strong>.</li>
                        </ol>
                        <button type="button" class="mt-3 text-xs text-ink-muted underline" @click="iosHelp = false">Fechar</button>
                    </div>
                </div>
                <button
                    type="button"
                    class="grid size-10 place-items-center rounded-lg text-ink-muted hover:bg-surface hover:text-accent"
                    :aria-label="theme === 'dark' ? 'Usar tema claro' : 'Usar tema escuro'"
                    @click="toggleTheme"
                >
                    <Icon :name="theme === 'dark' ? 'sun' : 'moon'" />
                </button>

                <!-- Cor de destaque -->
                <div class="relative" data-popover>
                    <button
                        type="button"
                        class="grid size-10 place-items-center rounded-lg text-ink-muted hover:bg-surface hover:text-accent"
                        aria-label="Cor de destaque do painel"
                        :aria-expanded="openMenu === 'accent'"
                        @click="toggle('accent')"
                    >
                        <Icon name="palette" />
                    </button>
                    <div v-if="openMenu === 'accent'" class="absolute right-0 top-full z-10 mt-2 w-56 rounded-xl bg-surface-raised p-4 shadow-xl ring-1 ring-line">
                        <p class="mb-3 text-xs font-semibold uppercase tracking-widest text-ink-muted">Cor do painel</p>
                        <div class="grid grid-cols-6 gap-2">
                            <button
                                v-for="a in ACCENTS"
                                :key="a.key"
                                type="button"
                                class="size-7 rounded-full ring-offset-2 ring-offset-surface-raised"
                                :class="accent === a.key ? 'ring-2 ring-ink' : ''"
                                :style="{ background: a.color }"
                                :aria-label="a.label"
                                :aria-pressed="accent === a.key"
                                @click="setAccent(a.key)"
                            />
                        </div>
                    </div>
                </div>

                <a
                    :href="tenant?.siteUrl"
                    target="_blank"
                    rel="noopener"
                    class="hidden size-10 place-items-center rounded-lg text-ink-muted hover:bg-surface hover:text-accent sm:grid"
                    aria-label="Ver meu site"
                    title="Ver meu site"
                >
                    <Icon name="site" />
                </a>

                <Link
                    href="/painel/agenda"
                    class="relative grid size-10 place-items-center rounded-lg text-ink-muted hover:bg-surface hover:text-accent"
                    :aria-label="awaiting ? `${awaiting} pedido(s) aguardando você` : 'Nenhum pedido aguardando'"
                >
                    <Icon name="bell" />
                    <span v-if="awaiting" class="absolute right-1 top-1 grid min-w-[18px] place-items-center rounded-full bg-accent px-1 text-[10px] font-bold leading-[18px] text-accent-ink">
                        {{ awaiting > 99 ? '99+' : awaiting }}
                    </span>
                </Link>

                <!-- Usuária -->
                <div class="relative ml-1" data-popover>
                    <button
                        type="button"
                        class="grid size-10 place-items-center rounded-lg bg-accent text-sm font-bold text-accent-ink"
                        :aria-label="`Menu de ${user?.name ?? 'usuária'}`"
                        :aria-expanded="openMenu === 'user'"
                        @click="toggle('user')"
                    >
                        {{ initials }}
                    </button>
                    <div v-if="openMenu === 'user'" class="absolute right-0 top-full z-10 mt-2 w-56 overflow-hidden rounded-xl bg-surface-raised py-1 text-sm shadow-xl ring-1 ring-line">
                        <div class="border-b border-line px-4 py-3">
                            <p class="truncate font-semibold">{{ user?.name }}</p>
                            <p class="truncate text-xs text-ink-muted">{{ user?.email }}</p>
                        </div>
                        <a :href="tenant?.siteUrl" target="_blank" rel="noopener" class="flex items-center gap-2 px-4 py-2 hover:bg-surface"><Icon name="external" :size="16" />Ver meu site</a>
                        <Link href="/painel/assinatura" class="flex items-center gap-2 px-4 py-2 hover:bg-surface"><Icon name="assinatura" :size="16" />Assinatura</Link>
                        <button type="button" class="flex w-full items-center gap-2 px-4 py-2 text-left text-danger hover:bg-surface" @click="logout"><Icon name="logout" :size="16" />Sair</button>
                    </div>
                </div>
            </div>
        </header>

        <!-- ── Conteúdo ─────────────────────────────────── -->
        <main class="px-4 pb-10 pt-6 transition-all duration-200 sm:px-6 lg:pt-8 xl:px-8" :class="mini ? 'lg:ml-[88px]' : 'lg:ml-[260px]'">
            <div v-if="impersonatedBy" class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-ink px-5 py-3 text-sm text-surface" role="alert">
                <span>Modo admin: <strong>{{ impersonatedBy }}</strong> está vendo o painel de {{ tenant?.name }}. Tudo fica registrado na auditoria.</span>
                <button type="button" class="rounded-lg bg-surface/15 px-3 py-1.5 font-semibold hover:bg-surface/25" @click="leaveImpersonation">Sair do modo admin</button>
            </div>
            <div
                v-if="tenant && (!tenant.allowsModules || tenant.status === 'overdue')"
                class="mb-6 rounded-xl bg-danger/10 px-5 py-4 text-sm text-ink ring-1 ring-danger/30"
                role="alert"
            >
                <template v-if="tenant.status === 'pending'">Sua conta será liberada assim que a 1ª mensalidade for paga.</template>
                <template v-else-if="tenant.status === 'overdue'">Mensalidade em atraso. Pague para evitar a suspensão da conta e do site.</template>
                <template v-else>Sua assinatura está <strong>{{ tenant.statusLabel.toLowerCase() }}</strong>. Os módulos ficam bloqueados até a regularização.</template>
                <Link href="/painel/assinatura" class="ml-1 font-semibold underline underline-offset-4">Ver assinatura</Link>
            </div>

            <div v-if="!dismissed && (flash.success || flash.error)" class="mb-6 space-y-2">
                <div v-if="flash.error" class="flex items-start justify-between gap-4 rounded-xl bg-danger/10 px-5 py-3 text-sm ring-1 ring-danger/30" role="alert">
                    <span>{{ flash.error }}</span>
                    <button type="button" aria-label="Fechar aviso" class="text-ink-muted" @click="dismissed = true"><Icon name="close" :size="16" /></button>
                </div>
                <div v-else-if="flash.success" class="flex items-start justify-between gap-4 rounded-xl bg-success/10 px-5 py-3 text-sm ring-1 ring-success/30" role="status">
                    <span>{{ flash.success }}</span>
                    <button type="button" aria-label="Fechar aviso" class="text-ink-muted" @click="dismissed = true"><Icon name="close" :size="16" /></button>
                </div>
            </div>

            <div v-if="$slots.actions" class="mb-6 flex flex-wrap items-center justify-end gap-2">
                <slot name="actions" />
            </div>
            <h1 v-if="title" class="sr-only">{{ title }}</h1>

            <slot />

            <footer class="mt-10 text-center text-xs text-ink-muted">© {{ year }} {{ tenant?.name }} · Painel da profissional</footer>
        </main>
    </div>
</template>
