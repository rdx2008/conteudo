<script setup>
import { computed, ref } from 'vue';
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
const currentUrl = computed(() => page.url);

// Barra inferior do celular: os 3 primeiros destinos + "Mais".
const mobilePrimary = computed(() => modules.value.slice(0, 3));

function isCurrent(url) {
    try {
        return new URL(url, window.location.origin).pathname === currentUrl.value.split('?')[0];
    } catch {
        return false;
    }
}

function logout() {
    router.post('/sair');
}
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

            <nav class="flex-1 space-y-1 overflow-y-auto px-3">
                <Link
                    href="/painel"
                    class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium"
                    :class="currentUrl === '/painel' ? 'bg-accent text-accent-ink' : 'hover:bg-surface'"
                >
                    <span aria-hidden="true">📊</span>
                    <span>Visão geral</span>
                </Link>

                <Link
                    v-for="item in modules"
                    :key="item.slug"
                    :href="item.url"
                    class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium"
                    :class="
                        isCurrent(item.url)
                            ? 'bg-accent text-accent-ink'
                            : ['hover:bg-surface', item.active ? '' : 'text-ink-muted']
                    "
                >
                    <span aria-hidden="true">{{ item.icon }}</span>
                    <span class="flex-1">{{ item.label }}</span>
                    <span v-if="!item.active" aria-label="Módulo não contratado" title="Módulo não contratado">🔒</span>
                </Link>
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
                v-if="tenant && !tenant.allowsModules"
                class="mb-6 rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm"
                role="alert"
            >
                Sua assinatura está <strong>{{ tenant.statusLabel.toLowerCase() }}</strong>. Os módulos ficam bloqueados até a regularização.
            </div>

            <h1 v-if="title" class="mb-6 font-display text-4xl font-semibold">{{ title }}</h1>

            <slot />
        </main>

        <!-- Barra inferior (celular) -->
        <nav class="fixed inset-x-0 bottom-0 z-20 grid grid-cols-5 border-t border-line bg-surface-raised lg:hidden" aria-label="Navegação do painel">
            <Link href="/painel" class="flex flex-col items-center gap-1 py-2 text-[11px]" :class="currentUrl === '/painel' ? 'text-accent' : ''">
                <span aria-hidden="true" class="text-lg">📊</span>Painel
            </Link>
            <Link
                v-for="item in mobilePrimary"
                :key="item.slug"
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
            <div class="absolute inset-x-0 bottom-0 rounded-t-2xl bg-surface-raised p-4" role="dialog" aria-label="Mais opções" @click.stop>
                <Link
                    v-for="item in modules.slice(3)"
                    :key="item.slug"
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
