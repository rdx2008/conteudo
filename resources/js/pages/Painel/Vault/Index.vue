<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Modal from '../../../components/Modal.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { money } from '../../../composables/format';

const props = defineProps({
    items: { type: Array, required: true },
    watermarkName: { type: String, required: true },
    publicUrl: { type: String, required: true },
    tiers: { type: Array, required: true },
});

const open = ref(false);
const form = useForm({ title: '', description: '', access_tier: 'purchase', price: '', watermark: true, is_pinned: false, is_published: false });

function create() {
    form.post('/painel/packs', { preserveScroll: true, onSuccess: () => (open.value = false) });
}

const wm = useForm({ watermark_name: props.watermarkName });
</script>

<template>
    <Head title="Packs" />

    <PainelLayout title="Packs +18">
        <template #actions>
            <button type="button" class="btn-primary" @click="form.reset(); open = true">+ Novo pack</button>
        </template>

        <p class="mb-4 text-sm text-ink-muted">
            Página pública: <a :href="publicUrl" target="_blank" rel="noopener" class="underline underline-offset-4">{{ publicUrl }}</a>.
            Quem visita confirma ter 18 anos antes de ver qualquer pack.
        </p>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <ul v-if="items.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="i in items" :key="i.id">
                    <Link :href="`/painel/packs/${i.id}`" class="card block overflow-hidden p-0 hover:border-accent">
                        <div class="aspect-[4/3] bg-line/60">
                            <img v-if="i.previewUrl" :src="i.previewUrl" alt="" class="h-full w-full object-cover" loading="lazy" />
                            <div v-else class="flex h-full items-center justify-center text-3xl" aria-hidden="true">🖼️</div>
                        </div>
                        <div class="space-y-1 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate font-medium">{{ i.isPinned ? '📌 ' : '' }}{{ i.title }}</p>
                                <StatusBadge :tone="i.isPublished ? 'success' : 'neutral'" :label="i.isPublished ? 'Publicado' : 'Rascunho'" />
                            </div>
                            <p class="text-xs text-ink-muted">
                                {{ i.accessTier === 'purchase' ? money(i.priceCents) : i.accessLabel }} ·
                                {{ i.mediaCount }} mídia(s) · {{ i.grantsCount }} acesso(s) · {{ i.views }} visualizações
                            </p>
                        </div>
                    </Link>
                </li>
            </ul>
            <p v-else class="card text-center text-ink-muted">Nenhum pack ainda. Crie o primeiro e envie as fotos e vídeos.</p>

            <aside class="space-y-6">
                <section class="card" aria-labelledby="marca">
                    <h2 id="marca" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Marca d'água</h2>
                    <form class="space-y-3" @submit.prevent="wm.put('/painel/packs/marca-dagua', { preserveScroll: true })">
                        <Field id="wm" label="Texto nas imagens" hint="Aplicada numa cópia; o original não muda." :error="wm.errors.watermark_name" v-slot="{ describedby, invalid }">
                            <input id="wm" v-model="wm.watermark_name" class="input" maxlength="60" required :aria-invalid="invalid" :aria-describedby="describedby" />
                        </Field>
                        <button type="submit" class="btn-primary w-full" :disabled="wm.processing || !wm.isDirty">Salvar</button>
                    </form>
                </section>
            </aside>
        </div>

        <Modal :open="open" title="Novo pack" @close="open = false">
            <form class="space-y-4" @submit.prevent="create">
                <Field id="n-titulo" label="Título" :error="form.errors.title" v-slot="{ describedby, invalid }">
                    <input id="n-titulo" v-model="form.title" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>
                <div class="grid grid-cols-2 gap-3">
                    <Field id="n-acesso" label="Acesso" :error="form.errors.access_tier" v-slot="{ describedby }">
                        <select id="n-acesso" v-model="form.access_tier" class="input" :aria-describedby="describedby">
                            <option v-for="t in tiers" :key="t.value" :value="t.value">{{ t.label }}</option>
                        </select>
                    </Field>
                    <Field v-if="form.access_tier === 'purchase'" id="n-preco" label="Preço (R$)" :error="form.errors.price" v-slot="{ describedby, invalid }">
                        <input id="n-preco" v-model="form.price" type="number" min="1" step="0.01" inputmode="decimal" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                </div>
                <Field id="n-desc" label="Descrição" :error="form.errors.description" v-slot="{ describedby }">
                    <textarea id="n-desc" v-model="form.description" rows="3" class="input" :aria-describedby="describedby" />
                </Field>
                <p class="text-xs text-ink-muted">O pack nasce como rascunho. Publique depois de enviar as mídias.</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="open = false">Cancelar</button>
                    <button type="submit" class="btn-primary" :disabled="form.processing">Criar</button>
                </div>
            </form>
        </Modal>
    </PainelLayout>
</template>
