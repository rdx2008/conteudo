<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';

const props = defineProps({
    item: { type: Object, required: true },
    media: { type: Array, required: true },
    grants: { type: Array, required: true },
    customers: { type: Array, required: true },
    tiers: { type: Array, required: true },
    terms: { type: String, required: true },
    limits: { type: Object, required: true },
    publicUrl: { type: String, required: true },
});

/* Dados do pack */
const form = useForm({
    title: props.item.title,
    description: props.item.description ?? '',
    access_tier: props.item.accessTier,
    price: props.item.priceCents ? (props.item.priceCents / 100).toFixed(2) : '',
    watermark: props.item.watermark,
    is_pinned: props.item.isPinned,
    is_published: props.item.isPublished,
});

function save() {
    form.put(`/painel/packs/${props.item.id}`, { preserveScroll: true, onSuccess: () => form.defaults() });
}

function destroy() {
    if (window.confirm(`Excluir o pack "${props.item.title}" e todas as mídias? Quem comprou perde o acesso.`)) {
        router.delete(`/painel/packs/${props.item.id}`);
    }
}

/* Envio */
const fileInput = ref(null);
const upload = useForm({ files: [], external_urls: [], consent: false });
const externalUrl = ref('');

function pickFiles(event) {
    upload.files = Array.from(event.target.files ?? []);
}

function sendUpload() {
    upload.external_urls = externalUrl.value.trim() ? [externalUrl.value.trim()] : [];
    upload.post(`/painel/packs/${props.item.id}/midias`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            upload.reset();
            externalUrl.value = '';
            if (fileInput.value) fileInput.value.value = '';
        },
    });
}

function uploadErrors() {
    return Object.entries(upload.errors).map(([, message]) => message);
}

/* Mídias */
const move = (m, direction) => router.post(`/painel/packs/${props.item.id}/midias/${m.id}/mover`, { direction }, { preserveScroll: true });
const setPreview = (m) => router.post(`/painel/packs/${props.item.id}/midias/${m.id}/capa`, {}, { preserveScroll: true });
function removeMedia(m) {
    if (window.confirm('Excluir esta mídia?')) {
        router.delete(`/painel/packs/${props.item.id}/midias/${m.id}`, { preserveScroll: true });
    }
}

/* Acessos */
const grantForm = useForm({ customer_id: '' });
const grant = () => grantForm.post(`/painel/packs/${props.item.id}/acessos`, { preserveScroll: true, onSuccess: () => grantForm.reset() });
function revoke(g) {
    if (window.confirm(`Remover o acesso de ${g.customer}?`)) {
        router.delete(`/painel/packs/${props.item.id}/acessos/${g.customerId}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="item.title" />

    <PainelLayout :title="item.title">
        <template #actions>
            <a :href="publicUrl" target="_blank" rel="noopener" class="btn-ghost">Ver no site</a>
        </template>

        <Link href="/painel/packs" class="text-sm text-ink-muted underline underline-offset-4">← Packs</Link>

        <div class="mt-4 grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0 space-y-6">
                <!-- Envio -->
                <section class="card" aria-labelledby="envio">
                    <h2 id="envio" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Enviar mídias</h2>
                    <p class="mb-4 text-sm text-ink-muted">
                        Fotos JPG, PNG ou WEBP até {{ limits.imageMb }} MB; vídeos MP4, WEBM ou MOV até {{ limits.videoMb }} MB.
                        Os arquivos ficam privados e só saem por link temporário.
                    </p>
                    <form class="space-y-4" @submit.prevent="sendUpload">
                        <Field id="arquivos" label="Arquivos" v-slot="{ describedby }">
                            <input id="arquivos" ref="fileInput" type="file" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime" class="input" :aria-describedby="describedby" @change="pickFiles" />
                        </Field>
                        <Field id="externo" label="Ou link de mídia externa (https)" v-slot="{ describedby }">
                            <input id="externo" v-model="externalUrl" type="url" placeholder="https://…" class="input" :aria-describedby="describedby" />
                        </Field>
                        <label class="flex items-start gap-2 rounded-lg border border-line p-3 text-sm">
                            <input v-model="upload.consent" type="checkbox" class="mt-1 accent-[var(--mbp-accent)]" required />
                            <span>{{ terms }}</span>
                        </label>
                        <div v-if="Object.keys(upload.errors).length" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-sm" role="alert">
                            <p v-for="(message, i) in uploadErrors()" :key="i">{{ message }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <button type="submit" class="btn-primary" :disabled="upload.processing || !upload.consent">Enviar</button>
                            <progress v-if="upload.progress" :value="upload.progress.percentage" max="100" class="flex-1">{{ upload.progress.percentage }}%</progress>
                        </div>
                    </form>
                </section>

                <!-- Mídias -->
                <section class="card" aria-labelledby="midias">
                    <h2 id="midias" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Mídias ({{ media.length }})</h2>
                    <ul v-if="media.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <li v-for="(m, index) in media" :key="m.id" class="overflow-hidden rounded-xl border border-line">
                            <div class="aspect-square bg-line/60">
                                <img v-if="m.type === 'image'" :src="m.url" alt="" class="h-full w-full object-cover" loading="lazy" />
                                <video v-else-if="m.type === 'video'" :src="m.url" preload="metadata" controls class="h-full w-full object-cover"></video>
                                <a v-else :href="m.url" target="_blank" rel="noopener" class="flex h-full items-center justify-center text-sm underline">Mídia externa</a>
                            </div>
                            <div class="flex flex-wrap items-center gap-1 p-2 text-xs">
                                <span v-if="m.isPreview" class="rounded-full bg-accent px-2 py-0.5 font-semibold text-accent-ink">Capa</span>
                                <span v-if="m.sizeMb" class="text-ink-muted">{{ m.sizeMb }} MB</span>
                                <span class="flex-1" />
                                <button type="button" class="rounded px-1.5 py-0.5 hover:bg-line" :disabled="index === 0" aria-label="Mover para cima" @click="move(m, 'up')">↑</button>
                                <button type="button" class="rounded px-1.5 py-0.5 hover:bg-line" :disabled="index === media.length - 1" aria-label="Mover para baixo" @click="move(m, 'down')">↓</button>
                                <button v-if="m.type === 'image' && !m.isPreview" type="button" class="rounded px-1.5 py-0.5 hover:bg-line" @click="setPreview(m)">Usar como capa</button>
                                <button type="button" class="rounded px-1.5 py-0.5 text-danger hover:bg-line" @click="removeMedia(m)">Excluir</button>
                            </div>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-ink-muted">Nenhuma mídia ainda.</p>
                </section>
            </div>

            <aside class="space-y-6">
                <section class="card" aria-labelledby="dados">
                    <h2 id="dados" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Pack</h2>
                    <form class="space-y-4" @submit.prevent="save">
                        <Field id="e-titulo" label="Título" :error="form.errors.title" v-slot="{ describedby, invalid }">
                            <input id="e-titulo" v-model="form.title" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                        </Field>
                        <Field id="e-acesso" label="Acesso" :error="form.errors.access_tier" v-slot="{ describedby }">
                            <select id="e-acesso" v-model="form.access_tier" class="input" :aria-describedby="describedby">
                                <option v-for="t in tiers" :key="t.value" :value="t.value">{{ t.label }}</option>
                            </select>
                        </Field>
                        <Field v-if="form.access_tier === 'purchase'" id="e-preco" label="Preço (R$)" :error="form.errors.price" v-slot="{ describedby, invalid }">
                            <input id="e-preco" v-model="form.price" type="number" min="1" step="0.01" inputmode="decimal" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                        </Field>
                        <Field id="e-desc" label="Descrição" :error="form.errors.description" v-slot="{ describedby }">
                            <textarea id="e-desc" v-model="form.description" rows="4" class="input" :aria-describedby="describedby" />
                        </Field>
                        <label class="flex items-center gap-2 text-sm">
                            <input v-model="form.watermark" type="checkbox" class="accent-[var(--mbp-accent)]" />
                            Mostrar imagens com marca d'água
                        </label>
                        <label class="flex items-center gap-2 text-sm">
                            <input v-model="form.is_pinned" type="checkbox" class="accent-[var(--mbp-accent)]" />
                            Fixar no topo
                        </label>
                        <label class="flex items-center gap-2 text-sm">
                            <input v-model="form.is_published" type="checkbox" class="accent-[var(--mbp-accent)]" />
                            Publicado no site
                        </label>
                        <p v-if="form.errors.is_published" class="text-sm text-danger">{{ form.errors.is_published }}</p>
                        <button type="submit" class="btn-primary w-full" :disabled="form.processing || !form.isDirty">Salvar</button>
                    </form>
                    <p class="mt-3 text-xs text-ink-muted">{{ item.views }} visualizações · {{ item.favorites }} favoritos</p>
                    <button type="button" class="btn-danger mt-4 w-full" @click="destroy">Excluir pack</button>
                </section>

                <section class="card" aria-labelledby="acessos">
                    <h2 id="acessos" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Quem tem acesso</h2>
                    <form class="mb-4 flex gap-2" @submit.prevent="grant">
                        <label for="ac-cliente" class="sr-only">Cliente</label>
                        <select id="ac-cliente" v-model="grantForm.customer_id" class="input" required>
                            <option value="" disabled>Liberar para…</option>
                            <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                        <button type="submit" class="btn-ghost" :disabled="grantForm.processing">Liberar</button>
                    </form>
                    <p v-if="grantForm.errors.customer_id" class="mb-2 text-sm text-danger">{{ grantForm.errors.customer_id }}</p>
                    <ul v-if="grants.length" class="divide-y divide-line text-sm">
                        <li v-for="g in grants" :key="g.customerId" class="flex items-center justify-between gap-2 py-2">
                            <span>
                                {{ g.customer }}
                                <span class="block text-xs text-ink-muted">{{ g.source }} · {{ g.at }}</span>
                            </span>
                            <button type="button" class="text-xs text-danger underline-offset-4 hover:underline" @click="revoke(g)">Remover</button>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-ink-muted">Ninguém ainda.</p>
                    <StatusBadge v-if="item.accessTier !== 'purchase'" class="mt-3" tone="neutral" :label="item.accessTier === 'free' ? 'Pack grátis: todos veem' : 'VIPs também veem'" />
                </section>
            </aside>
        </div>
    </PainelLayout>
</template>
