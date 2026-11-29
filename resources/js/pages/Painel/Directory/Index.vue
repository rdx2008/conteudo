<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';

const props = defineProps({
    listing: { type: Object, required: true },
    types: { type: Array, required: true },
    maxPhotos: { type: Number, required: true },
    moderated: { type: Boolean, required: true },
});

const form = useForm({
    title: props.listing.title,
    description: props.listing.description,
    city: props.listing.city,
    state: props.listing.state,
    neighborhood: props.listing.neighborhood,
    types: [...props.listing.types],
});
const save = () => form.put('/painel/anuncio', { preserveScroll: true });

const uploading = ref('');
function upload(url, kind, event) {
    const file = event.target.files?.[0];
    if (!file) return;
    uploading.value = kind;
    router.post(url, { file }, { forceFormData: true, preserveScroll: true, onFinish: () => { uploading.value = ''; event.target.value = ''; } });
}
function removePhoto(i) {
    if (window.confirm('Remover esta foto?')) router.delete(`/painel/anuncio/fotos/${i}`, { preserveScroll: true });
}

const publish = () => router.post('/painel/anuncio/publicar', {}, { preserveScroll: true });
function unpublish() {
    if (window.confirm('Tirar o anúncio do diretório? Ele só volta quando você publicar de novo.')) router.post('/painel/anuncio/despublicar', {}, { preserveScroll: true });
}

const states = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];
</script>

<template>
    <Head title="Anúncio no diretório" />

    <PainelLayout title="Anúncio no diretório">
        <template #actions>
            <a v-if="listing.status === 'published'" :href="listing.publicUrl" target="_blank" rel="noopener" class="btn-ghost">Ver anúncio ↗</a>
            <button v-if="listing.status === 'published' || listing.status === 'pending'" type="button" class="btn-ghost" @click="unpublish">Despublicar</button>
            <button v-else type="button" class="btn-primary" @click="publish">{{ moderated ? 'Enviar para análise' : 'Publicar' }}</button>
        </template>

        <section class="card mb-6 flex flex-wrap items-center gap-6" aria-label="Situação">
            <div class="flex items-center gap-2">
                <StatusBadge :tone="listing.tone" :label="listing.statusLabel" />
                <span v-if="listing.autoHidden" class="text-xs text-danger">Oculto enquanto a assinatura estiver suspensa</span>
            </div>
            <div><p class="text-2xl font-semibold tabular-nums">{{ listing.views }}</p><p class="text-xs text-ink-muted">visualizações</p></div>
            <div><p class="text-2xl font-semibold tabular-nums">{{ listing.bookingClicks }}</p><p class="text-xs text-ink-muted">cliques em Agendar</p></div>
            <p v-if="listing.rejectionReason" class="w-full text-sm text-danger">Motivo da recusa: {{ listing.rejectionReason }}</p>
            <p v-if="$page.props.errors?.listing" class="w-full text-sm text-danger">{{ $page.props.errors.listing }}</p>
        </section>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <section class="card min-w-0" aria-labelledby="dados">
                <h2 id="dados" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Dados do anúncio</h2>
                <form class="space-y-4" @submit.prevent="save">
                    <Field id="d-title" label="Título" :error="form.errors.title" v-slot="{ describedby }">
                        <input id="d-title" v-model="form.title" type="text" maxlength="120" class="input" required :aria-describedby="describedby" />
                    </Field>
                    <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_6rem]">
                        <Field id="d-city" label="Cidade" :error="form.errors.city" v-slot="{ describedby }">
                            <input id="d-city" v-model="form.city" type="text" maxlength="120" class="input" required :aria-describedby="describedby" />
                        </Field>
                        <Field id="d-state" label="UF" :error="form.errors.state" v-slot="{ describedby }">
                            <select id="d-state" v-model="form.state" class="input" required :aria-describedby="describedby">
                                <option value="" disabled>—</option>
                                <option v-for="uf in states" :key="uf" :value="uf">{{ uf }}</option>
                            </select>
                        </Field>
                    </div>
                    <Field id="d-bairro" label="Bairro (opcional)" :error="form.errors.neighborhood" v-slot="{ describedby }">
                        <input id="d-bairro" v-model="form.neighborhood" type="text" maxlength="120" class="input" :aria-describedby="describedby" />
                    </Field>
                    <Field id="d-desc" label="Descrição" hint="Linha em branco separa parágrafos." :error="form.errors.description" v-slot="{ describedby }">
                        <textarea id="d-desc" v-model="form.description" rows="6" maxlength="3000" class="input" :aria-describedby="describedby" />
                    </Field>
                    <fieldset>
                        <legend class="mb-2 text-sm font-medium">Tipos de massagem</legend>
                        <div class="flex flex-wrap gap-2">
                            <label v-for="t in types" :key="t.id" class="flex cursor-pointer items-center gap-2 rounded-full border px-3 py-1.5 text-sm" :class="form.types.includes(t.id) ? 'border-accent' : 'border-line'">
                                <input v-model="form.types" type="checkbox" :value="t.id" class="accent-[var(--mbp-accent)]" />
                                {{ t.name }}
                            </label>
                        </div>
                        <p v-if="form.errors.types" class="mt-1 text-sm text-danger">{{ form.errors.types }}</p>
                    </fieldset>
                    <button type="submit" class="btn-primary" :disabled="form.processing">Salvar</button>
                </form>
            </section>

            <section class="card min-w-0" aria-labelledby="fotos">
                <h2 id="fotos" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Fotos</h2>
                <div class="mb-6 flex items-center gap-4">
                    <div class="h-32 w-24 shrink-0 overflow-hidden rounded-lg border border-line bg-surface">
                        <img v-if="listing.cover" :src="listing.cover" alt="Capa" class="h-full w-full object-cover" />
                    </div>
                    <div>
                        <p class="text-sm font-medium">Capa</p>
                        <p class="mb-2 text-xs text-ink-muted">Vertical. Obrigatória para publicar.</p>
                        <label class="btn-ghost cursor-pointer py-1.5">
                            {{ uploading === 'cover' ? 'Enviando…' : 'Trocar capa' }}
                            <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" :disabled="!!uploading" @change="upload('/painel/anuncio/capa', 'cover', $event)" />
                        </label>
                    </div>
                </div>
                <p class="mb-2 text-sm font-medium">Galeria ({{ listing.photos.length }}/{{ maxPhotos }})</p>
                <ul class="grid grid-cols-3 gap-2">
                    <li v-for="(url, i) in listing.photos" :key="url" class="group relative aspect-square overflow-hidden rounded-lg border border-line">
                        <img :src="url" alt="" class="h-full w-full object-cover" />
                        <button type="button" class="absolute right-1 top-1 rounded-full bg-black/70 px-2 text-xs text-white" :aria-label="`Remover foto ${i + 1}`" @click="removePhoto(i)">✕</button>
                    </li>
                    <li v-if="listing.photos.length < maxPhotos">
                        <label class="flex aspect-square cursor-pointer items-center justify-center rounded-lg border border-dashed border-line text-sm text-ink-muted">
                            {{ uploading === 'photo' ? 'Enviando…' : '+ Foto' }}
                            <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" :disabled="!!uploading" @change="upload('/painel/anuncio/fotos', 'photo', $event)" />
                        </label>
                    </li>
                </ul>
                <p v-if="$page.props.errors?.file" class="mt-2 text-sm text-danger">{{ $page.props.errors.file }}</p>
            </section>
        </div>
    </PainelLayout>
</template>
