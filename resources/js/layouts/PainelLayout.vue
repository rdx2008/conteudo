<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useTheme } from '../composables/useTheme';

defineProps({
    title: { type: String, default: '' },
});

const page = usePage();
const { theme, toggleTheme } = useTheme();
const drawerOpen = ref(false);

const tenant = computed(() => page.props.tenant);
const user = computed(() => page.props.auth?.user);
const modules = computed(() => page.props.modules ?? []);
const currentPath = computed(() => page.url.split('?')[0]);

/*
| A agenda (módulo base) abre em quatro itens: Agenda, Clientes, Serviços
| e Horários. Os outros módulos vêm depois, cada um com o seu cadeado.
*/
const nav = computed(() => {
    const scheduling = modules.value.find((m) => m.slug === 'scheduling');
    const active = scheduling?.active ?? false;

    const agenda = [
        { key: 'agenda', label: 'Agenda', icon: '📅', url: '/painel/agenda', active },
        { key: 'clientes', label: 'Clientes', icon: '👥', url: '/painel/clientes', active },
        { key: 'servicos', label: 'Serviços', icon: '💆', url: '/painel/servicos', active },
        { key: 'horarios', label: 'Horários', icon: '🕘', url: '/painel/horarios', active },
        { key: 'pagamentos', label: 'Pagamentos', icon: '💳', url: '/painel/pagamentos', active },
        { key: 'whatsapp', label: 'WhatsApp', icon: '💬', url: '/painel/whatsapp', active },
        { key: 'site', label: 'Meu site', icon: '🌐', url: '/painel/site', active },
        { key: 'dominio', label: 'Domínio', icon: '🔐', url: '/painel/dominio', active },
    ];

    const others = modules.value
        .filter((m) => m.slug !== 'scheduling')
        .map((m) => ({ key: m.slug, label: m.label, icon: m.icon, url: m.url, active: m.active }));

    // Assinatura sempre liberada: é por ela que a conta suspensa volta.
    const account = [{ key: 'assinatura', label: 'Assinatura', icon: '🧾', url: '/painel/assinatura', active: true }];

    return [...agenda, ...others, ...account];
});

const accountIndex = computed(() => nav.value.findIndex((item) => item.key === 'assinatura'));
// Primeiro item depois dos itens da agenda.
const modulesIndex = computed(() => nav.value.findIndex((item) => item.key === 'dominio') + 1);

const mobilePrimary = computed(() => nav.value.slice(0, 3));
const mobileMore = computed(() => nav.value.slice(3));

function isCurrent(url) {
    try {
        const path = new URL(url, window.location.origin).pathname;
        return currentPath.value === path || currentPath.value.startsWith(path + '/');
    } catch {
        return false;
    }
}

function logout() {
    router.post('/sair');
}

// Mensagens de retorno: sucesso, erro e regra de negócio violada.
const flash = computed(() => ({
    success: page.props.flash?.success,
    error: page.props.flash?.error || page.props.errors?.booking,
}));
const dismissed = ref(false);
watch(() => page.url + JSON.stringify(flash.value), () => (dismissed.value = false));
</script>

<template>
    <div class="min-h-screen bg-surface text-ink">
        <!-- Barra lateral (desktop) -->
        <aside
            class="fixed inset-y-0 left-0 hidden w-64 flex-col border-r border-line bg-surface-raised lg:flex"
            aria-label="Navegação do painel"
        >
            <div class="px-6 py-6">
                <p class="font-display text-2xl font-semibold leading-tight">{{ tenant?.name }}</p>
                <a :href="tenant?.siteUrl" class="text-xs text-ink-muted underline underline-offset-4" target="_blank" rel="noopener">
                    Ver meu site
                </a>
            </div>

            <nav class="flex-1 space-y-1 overflow-y-auto px-3 pb-4">
                <Link
                    href="/painel"
                    class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium"
                    :class="currentPath === '/painel' ? 'bg-accent text-accent-ink' : 'hover:bg-surface'"
                >
                    <span aria-hidden="true">📊</span>
                    <span>Visão geral</span>
                </Link>

                <template v-for="(item, index) in nav" :key="item.key">
                    <p v-if="index === modulesIndex" class="px-3 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-widest text-ink-muted">Módulos</p>
                    <p v-if="index === accountIndex" class="px-3 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-widest text-ink-muted">Conta</p>
                    <Link
                        :href="item.url"
                        class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium"
                        :class="isCurrent(item.url) ? 'bg-accent text-accent-ink' : ['hover:bg-surface', item.active ? '' : 'text-ink-muted']"
                        :aria-current="isCurrent(item.url) ? 'page' : undefined"
                    >
                        <span aria-hidden="true">{{ item.icon }}</span>
                        <span class="flex-1">{{ item.label }}</span>
                        <span v-if="!item.active" aria-label="Módulo não contratado" title="Módulo não contratado">🔒</span>
                    </Link>
                </template>
            </nav>

            <div class="border-t border-line px-6 py-4 text-sm">
                <p class="truncate font-medium">{{ user?.name }}</p>
                <div class="mt-2 flex items-center justify-between">
                    <button type="button" class="text-ink-muted underline underline-offset-4" @click="logout">Sair</button>
                    <button
                        type="button"
                        class="rounded-full border border-line px-3 py-1 text-xs"
                        :aria-label="theme === 'dark' ? 'Usar tema claro' : 'Usar tema escuro'"
                        @click="toggleTheme"
                    >
                        {{ theme === 'dark' ? '☀️ Claro' : '🌙 Escuro' }}
                    </button>
                </div>
            </div>
        </aside>

        <!-- Cabeçalho (celular) -->
        <header class="sticky top-0 z-20 flex items-center justify-between border-b border-line bg-surface-raised px-4 py-3 lg:hidden">
            <span class="font-display text-xl font-semibold">{{ tenant?.name }}</span>
            <button type="button" class="text-lg" :aria-label="theme === 'dark' ? 'Usar tema claro' : 'Usar tema escuro'" @click="toggleTheme">
                {{ theme === 'dark' ? '☀️' : '🌙' }}
            </button>
        </header>

        <main class="px-4 pb-28 pt-6 lg:ml-64 lg:px-10 lg:pb-10 lg:pt-10">
            <div
                v-if="tenant && (!tenant.allowsModules || tenant.status === 'overdue')"
                class="mb-6 rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm"
                role="alert"
            >
                <template v-if="tenant.status === 'pending'">Sua conta será liberada assim que a 1ª mensalidade for paga.</template>
                <template v-else-if="tenant.status === 'overdue'">Mensalidade em atraso. Pague para evitar a suspensão da conta e do site.</template>
                <template v-else>Sua assinatura está <strong>{{ tenant.statusLabel.toLowerCase() }}</strong>. Os módulos ficam bloqueados até a regularização.</template>
                <Link href="/painel/assinatura" class="ml-1 font-semibold underline underline-offset-4">Ver assinatura</Link>
            </div>

            <div v-if="!dismissed && (flash.success || flash.error)" class="mb-6 space-y-2">
                <div
                    v-if="flash.error"
                    class="flex items-start justify-between gap-4 rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm"
                    role="alert"
                >
                    <span>{{ flash.error }}</span>
                    <button type="button" aria-label="Fechar aviso" class="text-ink-muted" @click="dismissed = true">×</button>
                </div>
                <div
                    v-else-if="flash.success"
                    class="flex items-start justify-between gap-4 rounded-xl border border-success/40 bg-success/10 px-4 py-3 text-sm"
                    role="status"
                >
                    <span>{{ flash.success }}</span>
                    <button type="button" aria-label="Fechar aviso" class="text-ink-muted" @click="dismissed = true">×</button>
                </div>
            </div>

            <div v-if="title || $slots.actions" class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 v-if="title" class="font-display text-4xl font-semibold">{{ title }}</h1>
                <div class="flex flex-wrap gap-2"><slot name="actions" /></div>
            </div>

            <slot />
        </main>

        <!-- Barra inferior (celular) -->
        <nav class="fixed inset-x-0 bottom-0 z-20 grid grid-cols-5 border-t border-line bg-surface-raised lg:hidden" aria-label="Navegação do painel">
            <Link href="/painel" class="flex flex-col items-center gap-1 py-2 text-[11px]" :class="currentPath === '/painel' ? 'text-accent' : ''">
                <span aria-hidden="true" class="text-lg">📊</span>Painel
            </Link>
            <Link
                v-for="item in mobilePrimary"
                :key="item.key"
                :href="item.url"
                class="flex flex-col items-center gap-1 py-2 text-[11px]"
                :class="isCurrent(item.url) ? 'text-accent' : item.active ? '' : 'text-ink-muted'"
            >
                <span aria-hidden="true" class="text-lg">{{ item.icon }}</span>{{ item.label.split(' ')[0] }}
            </Link>
            <button type="button" class="flex flex-col items-center gap-1 py-2 text-[11px]" @click="drawerOpen = true">
                <span aria-hidden="true" class="text-lg">⋯</span>Mais
            </button>
        </nav>

        <!-- Gaveta "Mais" (celular) -->
        <div v-if="drawerOpen" class="fixed inset-0 z-30 bg-black/50 lg:hidden" @click="drawerOpen = false">
            <div class="absolute inset-x-0 bottom-0 max-h-[80vh] overflow-y-auto rounded-t-2xl bg-surface-raised p-4" role="dialog" aria-label="Mais opções" @click.stop>
                <Link
                    v-for="item in mobileMore"
                    :key="item.key"
                    :href="item.url"
                    class="flex items-center gap-3 rounded-lg px-3 py-3"
                    :class="item.active ? '' : 'text-ink-muted'"
                    @click="drawerOpen = false"
                >
                    <span aria-hidden="true">{{ item.icon }}</span>
                    <span class="flex-1">{{ item.label }}</span>
                    <span v-if="!item.active" aria-hidden="true">🔒</span>
                </Link>
                <button type="button" class="mt-2 w-full rounded-lg px-3 py-3 text-left text-ink-muted" @click="logout">Sair</button>
            </div>
        </div>
    </div>
</template>
