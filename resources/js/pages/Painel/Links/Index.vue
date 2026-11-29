<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Modal from '../../../components/Modal.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({
    pageUrl: { type: String, required: true },
    shortUrl: { type: String, required: true },
    visits: { type: Number, required: true },
    profile: { type: Object, required: true },
    style: { type: Object, required: true },
    shapes: { type: Object, required: true },
    backgrounds: { type: Object, required: true },
    buttons: { type: Array, required: true },
    maxCustom: { type: Number, required: true },
    tenantName: { type: String, required: true },
});

const form = useForm({
    name: props.profile.name,
    bio: props.profile.bio,
    instagram: props.profile.instagram,
    accent: props.style.accent,
    shape: props.style.shape,
    background: props.style.background,
});
const save = () => form.put('/painel/links', { preserveScroll: true });

const copied = ref(false);
async function copy() {
    await navigator.clipboard?.writeText(props.shortUrl);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}

function uploadPhoto(event) {
    const file = event.target.files?.[0];
    if (file) router.post('/painel/links/foto', { file }, { forceFormData: true, preserveScroll: true, onFinish: () => (event.target.value = '') });
}

function toggle(b) {
    router.put(`/painel/links/botoes/${b.id}`, { label: b.label, url: b.url, is_active: !b.isActive }, { preserveScroll: true });
}

function move(index, delta) {
    const ids = props.buttons.map((b) => b.id);
    const target = index + delta;
    if (target < 0 || target >= ids.length) return;
    [ids[index], ids[target]] = [ids[target], ids[index]];
    router.put('/painel/links/botoes/ordem', { ids }, { preserveScroll: true });
}

const editing = ref(null);
const open = ref(false);
const buttonForm = useForm({ label: '', url: '', is_active: true });
function edit(b = null) {
    editing.value = b;
    buttonForm.clearErrors();
    buttonForm.defaults({ label: b?.label ?? '', url: b?.url ?? '', is_active: b?.isActive ?? true });
    buttonForm.reset();
    open.value = true;
}
function submitButton() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? buttonForm.put(`/painel/links/botoes/${editing.value.id}`, options) : buttonForm.post('/painel/links/botoes', options);
}
function destroy(b) {
    if (window.confirm(`Excluir o botão "${b.label}"?`)) router.delete(`/painel/links/botoes/${b.id}`, { preserveScroll: true });
}
function resetStats() {
    if (window.confirm('Zerar visitas e cliques? Não dá para desfazer.')) router.post('/painel/links/zerar', {}, { preserveScroll: true });
}

const customCount = () => props.buttons.filter((b) => b.custom).length;
</script>

<template>
    <Head title="Link na bio" />

    <PainelLayout title="Link na bio">
        <template #actions>
            <a :href="pageUrl" target="_blank" rel="noopener" class="btn-ghost">Ver página ↗</a>
            <button type="button" class="btn-primary" :disabled="form.processing" @click="save">Salvar</button>
        </template>

        <section class="card mb-6 flex flex-wrap items-center gap-4" aria-label="Seu link">
            <div class="min-w-0 flex-1">
                <p class="text-xs uppercase tracking-widest text-ink-muted">Cole na bio do Instagram</p>
                <p class="truncate font-display text-2xl font-semibold">{{ shortUrl }}</p>
            </div>
            <button type="button" class="btn-primary" @click="copy">{{ copied ? 'Copiado ✓' : 'Copiar link' }}</button>
            <div class="text-center">
                <p class="text-2xl font-semibold tabular-nums">{{ visits }}</p>
                <p class="text-xs text-ink-muted">visitas</p>
            </div>
            <button type="button" class="btn-ghost py-1.5 text-xs" @click="resetStats">Zerar contagem</button>
        </section>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <section class="card min-w-0" aria-labelledby="perfil">
                <h2 id="perfil" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Perfil e estilo</h2>
                <div class="mb-4 flex items-center gap-4">
                    <div class="h-20 w-20 shrink-0 overflow-hidden rounded-full border border-line bg-surface">
                        <img v-if="profile.photo" :src="profile.photo" alt="" class="h-full w-full object-cover" />
                    </div>
                    <label class="btn-ghost cursor-pointer py-1.5">
                        Trocar foto
                        <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" @change="uploadPhoto" />
                    </label>
                </div>
                <div class="space-y-4">
                    <Field id="l-name" label="Nome exibido" :error="form.errors.name" v-slot="{ describedby }">
                        <input id="l-name" v-model="form.name" type="text" maxlength="80" class="input" :placeholder="tenantName" :aria-describedby="describedby" />
                    </Field>
                    <Field id="l-bio" label="Frase curta" :error="form.errors.bio" v-slot="{ describedby }">
                        <textarea id="l-bio" v-model="form.bio" rows="3" maxlength="300" class="input" :aria-describedby="describedby" />
                    </Field>
                    <Field id="l-ig" label="Instagram (@)" hint="Liga o botão Instagram." :error="form.errors.instagram" v-slot="{ describedby }">
                        <input id="l-ig" v-model="form.instagram" type="text" maxlength="40" class="input" placeholder="@seuperfil" :aria-describedby="describedby" />
                    </Field>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <Field id="l-accent" label="Cor de destaque" :error="form.errors.accent" v-slot="{ describedby }">
                            <input id="l-accent" v-model="form.accent" type="color" class="input h-11 p-1" :aria-describedby="describedby" />
                        </Field>
                        <Field id="l-shape" label="Botões" :error="form.errors.shape" v-slot="{ describedby }">
                            <select id="l-shape" v-model="form.shape" class="input" :aria-describedby="describedby">
                                <option v-for="(label, key) in shapes" :key="key" :value="key">{{ label }}</option>
                            </select>
                        </Field>
                        <Field id="l-bg" label="Fundo" :error="form.errors.background" v-slot="{ describedby }">
                            <select id="l-bg" v-model="form.background" class="input" :aria-describedby="describedby">
                                <option v-for="(label, key) in backgrounds" :key="key" :value="key">{{ label }}</option>
                            </select>
                        </Field>
                    </div>
                </div>
            </section>

            <section class="card min-w-0" aria-labelledby="botoes">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <h2 id="botoes" class="text-sm font-semibold uppercase tracking-widest text-accent">Botões</h2>
                    <button type="button" class="btn-ghost py-1.5" :disabled="customCount() >= maxCustom" @click="edit()">+ Botão livre</button>
                </div>
                <ul class="divide-y divide-line">
                    <li v-for="(b, i) in buttons" :key="b.id" class="flex flex-wrap items-center gap-2 py-2" :class="b.isActive && b.available && b.target ? '' : 'opacity-60'">
                        <span class="w-6 text-center" aria-hidden="true">{{ b.icon }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">{{ b.label }}</p>
                            <p class="truncate text-xs text-ink-muted">
                                <template v-if="!b.available">Módulo não contratado</template>
                                <template v-else-if="!b.target">{{ b.type === 'instagram' ? 'Informe o @ do Instagram' : 'Cadastre o WhatsApp nos dados do negócio' }}</template>
                                <template v-else>{{ b.clicks }} cliques</template>
                            </p>
                        </div>
                        <button type="button" class="btn-ghost px-2 py-1" :disabled="i === 0" :aria-label="`Subir ${b.label}`" @click="move(i, -1)">↑</button>
                        <button type="button" class="btn-ghost px-2 py-1" :disabled="i === buttons.length - 1" :aria-label="`Descer ${b.label}`" @click="move(i, 1)">↓</button>
                        <button type="button" class="btn-ghost py-1" @click="edit(b)">Editar</button>
                        <button type="button" class="btn-ghost py-1" @click="toggle(b)">{{ b.isActive ? 'Ocultar' : 'Mostrar' }}</button>
                        <button v-if="b.custom" type="button" class="btn-danger py-1" @click="destroy(b)">Excluir</button>
                    </li>
                </ul>
            </section>
        </div>

        <Modal :open="open" :title="editing ? 'Editar botão' : 'Novo botão livre'" @close="open = false">
            <form class="space-y-4" @submit.prevent="submitButton">
                <Field id="b-label" label="Texto do botão" :error="buttonForm.errors.label" v-slot="{ describedby }">
                    <input id="b-label" v-model="buttonForm.label" type="text" maxlength="60" class="input" required :aria-describedby="describedby" />
                </Field>
                <Field v-if="!editing || editing.custom" id="b-url" label="Endereço (https://…)" :error="buttonForm.errors.url" v-slot="{ describedby }">
                    <input id="b-url" v-model="buttonForm.url" type="url" class="input" required :aria-describedby="describedby" />
                </Field>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="buttonForm.is_active" type="checkbox" class="accent-[var(--mbp-accent)]" /> Mostrar na página
                </label>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="open = false">Cancelar</button>
                    <button type="submit" class="btn-primary" :disabled="buttonForm.processing">Salvar</button>
                </div>
            </form>
        </Modal>
    </PainelLayout>
</template>
