<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';

const props = defineProps({
    currentUrl: { type: String, required: true },
    domains: { type: Array, required: true },
    cnameTarget: { type: String, default: null },
    aRecord: { type: String, default: null },
    maxCustom: { type: Number, required: true },
});

const form = useForm({ host: '', register: false });
const add = () => form.post('/painel/dominio', { preserveScroll: true, onSuccess: () => form.reset() });

const post = (url) => router.post(url, {}, { preserveScroll: true });
function remove(d) {
    if (window.confirm(`Remover ${d.host}? O site deixa de abrir por esse endereço.`)) router.delete(`/painel/dominio/${d.id}`, { preserveScroll: true });
}

const customCount = () => props.domains.filter((d) => d.custom).length;
const platformPrimary = () => props.domains.some((d) => !d.custom && d.primary);

function expiryTone(days) {
    if (days === null) return '';
    if (days < 0) return 'text-danger';
    if (days <= 30) return 'text-danger';
    if (days <= 60) return 'text-accent';
    return 'text-success';
}

async function copy(text) {
    await navigator.clipboard?.writeText(text);
}
</script>

<template>
    <Head title="Domínio" />

    <PainelLayout title="Domínio">
        <p class="mb-6 text-sm text-ink-muted">
            Endereço principal do seu site: <a :href="currentUrl" target="_blank" rel="noopener" class="font-medium text-ink underline underline-offset-4">{{ currentUrl }}</a>
        </p>

        <section class="card mb-6" aria-labelledby="enderecos">
            <h2 id="enderecos" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Endereços</h2>
            <ul class="divide-y divide-line">
                <li v-for="d in domains" :key="d.id" class="py-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="min-w-0 flex-1 truncate font-medium">
                            {{ d.host }}
                            <span v-if="d.primary" class="ml-2 rounded-full bg-accent px-2 py-0.5 text-xs font-semibold text-accent-ink">Principal</span>
                        </p>
                        <StatusBadge :tone="d.tone" :label="d.custom ? d.status : 'Da plataforma'" />
                        <span v-if="d.expiresAt" class="text-xs" :class="expiryTone(d.daysLeft)">
                            vence {{ d.expiresAt }}<template v-if="d.daysLeft !== null"> ({{ d.daysLeft }} dias)</template>
                        </span>
                        <button v-if="d.custom && !d.verified" type="button" class="btn-primary py-1.5" @click="post(`/painel/dominio/${d.id}/verificar`)">Verificar agora</button>
                        <button v-if="d.custom && d.verified && !d.primary" type="button" class="btn-ghost py-1.5" @click="post(`/painel/dominio/${d.id}/principal`)">Usar como principal</button>
                        <button v-if="!d.custom && !d.primary" type="button" class="btn-ghost py-1.5" @click="post('/painel/dominio/plataforma')">Usar como principal</button>
                        <button v-if="d.custom" type="button" class="btn-danger py-1.5" @click="remove(d)">Remover</button>
                    </div>

                    <div v-if="d.custom && !d.verified" class="mt-3 rounded-xl border border-line bg-surface p-4 text-sm">
                        <p class="mb-2 font-medium">Configure no painel de DNS do seu domínio (Registro.br, Cloudflare…):</p>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="text-ink-muted">
                                    <tr><th class="py-1 pr-3">Tipo</th><th class="py-1 pr-3">Nome</th><th class="py-1">Valor</th></tr>
                                </thead>
                                <tbody class="font-mono">
                                    <tr>
                                        <td class="py-1 pr-3">TXT</td>
                                        <td class="py-1 pr-3">{{ d.txtName }}</td>
                                        <td class="py-1"><button type="button" class="underline underline-offset-2" title="Copiar" @click="copy(d.txtValue)">{{ d.txtValue }}</button></td>
                                    </tr>
                                    <tr v-if="cnameTarget">
                                        <td class="py-1 pr-3">CNAME</td>
                                        <td class="py-1 pr-3">{{ d.host }}</td>
                                        <td class="py-1">{{ cnameTarget }}</td>
                                    </tr>
                                    <tr v-if="aRecord">
                                        <td class="py-1 pr-3">A</td>
                                        <td class="py-1 pr-3">{{ d.host }}</td>
                                        <td class="py-1">{{ aRecord }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-if="cnameTarget && aRecord" class="mt-2 text-xs text-ink-muted">Use CNAME ou A, um dos dois. Domínio sem "www" (raiz) normalmente só aceita A.</p>
                        <p class="mt-2 text-xs text-ink-muted">O DNS pode levar algumas horas para propagar. Verificamos sozinhos uma vez por dia.</p>
                        <p v-if="d.lastError" class="mt-2 text-xs text-danger">Última verificação ({{ d.lastChecked }}): {{ d.lastError }}</p>
                    </div>
                </li>
            </ul>
        </section>

        <section class="card max-w-xl" aria-labelledby="novo">
            <h2 id="novo" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Adicionar domínio próprio</h2>
            <form v-if="customCount() < maxCustom" class="space-y-4" @submit.prevent="add">
                <Field id="host" label="Domínio" hint="Exemplo: www.meusite.com.br ou meusite.com.br" :error="form.errors.host" v-slot="{ describedby }">
                    <input id="host" v-model="form.host" type="text" class="input" required placeholder="www.meusite.com.br" :aria-describedby="describedby" />
                </Field>
                <label class="flex items-start gap-2 text-sm">
                    <input v-model="form.register" type="checkbox" class="mt-1 accent-[var(--mbp-accent)]" />
                    <span>Ainda não tenho este domínio: quero que a agência registre para mim.</span>
                </label>
                <button type="submit" class="btn-primary" :disabled="form.processing">Adicionar</button>
            </form>
            <p v-else class="text-sm text-ink-muted">Limite de {{ maxCustom }} domínios próprios.</p>
        </section>
    </PainelLayout>
</template>
