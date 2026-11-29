<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({
    template: { type: String, required: true },
    templates: { type: Array, required: true },
    texts: { type: Object, required: true },
    media: { type: Object, required: true },
    sections: { type: Array, required: true },
    siteUrl: { type: String, required: true },
    tenantName: { type: String, required: true },
});

const textValues = Object.fromEntries(Object.entries(props.texts).map(([k, v]) => [k, v.value]));
const form = useForm({
    template: props.template,
    texts: textValues,
    sections: props.sections.map((s) => ({ ...s })),
});

const save = () => form.put('/painel/site', { preserveScroll: true });

function move(index, delta) {
    const list = form.sections;
    const target = index + delta;
    if (target < 0 || target >= list.length) return;
    [list[index], list[target]] = [list[target], list[index]];
}

const groups = [
    {
        title: 'Capa',
        fields: [
            ['hero_eyebrow', 'Frase pequena acima do título'],
            ['hero_title', 'Título'],
            ['hero_highlight', 'Palavra em dourado'],
            ['hero_text', 'Texto da capa', true],
        ],
    },
    { title: 'Sobre', fields: [['about_title', 'Título'], ['about_text', 'Texto (linha em branco separa parágrafos)', true]] },
    { title: 'Frase em destaque e WhatsApp', fields: [['quote', 'Frase'], ['whatsapp_text', 'Mensagem pronta do WhatsApp']] },
    { title: 'Google e redes sociais (SEO)', fields: [['seo_title', 'Título da página'], ['seo_description', 'Descrição', true]] },
];

const mediaLabels = {
    logo: ['Logo', 'PNG com fundo transparente fica melhor. Aparece no topo e no rodapé.'],
    hero_image: ['Foto da capa', 'Usada no celular e enquanto o vídeo carrega. Horizontal, 1920 px.'],
    hero_video: ['Vídeo da capa', 'MP4 de até 30 MB, sem som. Curto (10 a 20 s) e em loop.'],
    about_image: ['Foto do "Sobre"', 'Vertical fica melhor.'],
    quote_image: ['Fundo da frase em destaque', 'Horizontal, escura.'],
};

const uploading = ref('');
function upload(field, event) {
    const file = event.target.files?.[0];
    if (!file) return;
    uploading.value = field;
    router.post(`/painel/site/midia/${field}`, { file }, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => {
            uploading.value = '';
            event.target.value = '';
        },
    });
}

function resetMedia(field) {
    const what = field === 'logo' ? 'remover o logo' : 'voltar para a mídia padrão do modelo';
    if (window.confirm(`Quer ${what}?`)) router.delete(`/painel/site/midia/${field}`, { preserveScroll: true });
}
</script>

<template>
    <Head title="Meu site" />

    <PainelLayout title="Meu site">
        <template #actions>
            <a :href="siteUrl" target="_blank" rel="noopener" class="btn-ghost">Ver site ↗</a>
            <button type="button" class="btn-primary" :disabled="form.processing" @click="save">Salvar</button>
        </template>

        <p class="mb-6 text-sm text-ink-muted">
            Seu site está em <a :href="siteUrl" target="_blank" rel="noopener" class="underline underline-offset-4">{{ siteUrl }}</a>.
            Campos em branco usam o texto padrão do modelo, mostrado em cinza.
        </p>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <div class="min-w-0 space-y-6">
                <section class="card" aria-labelledby="modelo">
                    <h2 id="modelo" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Modelo</h2>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label v-for="t in templates" :key="t.key" class="flex cursor-pointer items-center gap-3 rounded-lg border px-3 py-3 text-sm" :class="form.template === t.key ? 'border-accent' : 'border-line'">
                            <input v-model="form.template" type="radio" name="template" :value="t.key" class="accent-[var(--mbp-accent)]" />
                            <span>{{ t.label }}</span>
                        </label>
                    </div>
                </section>

                <section v-for="g in groups" :key="g.title" class="card" :aria-label="g.title">
                    <h2 class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">{{ g.title }}</h2>
                    <div class="space-y-4">
                        <Field v-for="[key, label, long] in g.fields" :id="`t-${key}`" :key="key" :label="label" :error="form.errors[`texts.${key}`]" v-slot="{ describedby }">
                            <textarea
                                v-if="long"
                                :id="`t-${key}`"
                                v-model="form.texts[key]"
                                rows="4"
                                class="input"
                                :maxlength="texts[key].max"
                                :placeholder="texts[key].placeholder"
                                :aria-describedby="describedby"
                            />
                            <input
                                v-else
                                :id="`t-${key}`"
                                v-model="form.texts[key]"
                                type="text"
                                class="input"
                                :maxlength="texts[key].max"
                                :placeholder="texts[key].placeholder"
                                :aria-describedby="describedby"
                            />
                        </Field>
                    </div>
                </section>
            </div>

            <div class="min-w-0 space-y-6">
                <section class="card" aria-labelledby="secoes">
                    <h2 id="secoes" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Seções</h2>
                    <p class="mb-3 text-xs text-ink-muted">A capa abre o site e o rodapé fecha. Seção sem conteúdo (sem pacotes, por exemplo) some sozinha.</p>
                    <ol class="divide-y divide-line">
                        <li v-for="(s, i) in form.sections" :key="s.key" class="flex items-center gap-2 py-2">
                            <span class="w-5 text-sm text-ink-muted">{{ i + 1 }}</span>
                            <label class="flex min-w-0 flex-1 items-center gap-2 text-sm">
                                <input v-model="s.visible" type="checkbox" class="accent-[var(--mbp-accent)]" />
                                <span :class="s.visible ? '' : 'text-ink-muted line-through'">{{ s.label }}</span>
                            </label>
                            <button type="button" class="btn-ghost px-2 py-1" :disabled="i === 0" :aria-label="`Subir ${s.label}`" @click="move(i, -1)">↑</button>
                            <button type="button" class="btn-ghost px-2 py-1" :disabled="i === form.sections.length - 1" :aria-label="`Descer ${s.label}`" @click="move(i, 1)">↓</button>
                        </li>
                    </ol>
                </section>

                <section class="card" aria-labelledby="midias">
                    <h2 id="midias" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Fotos e vídeo</h2>
                    <ul class="space-y-4">
                        <li v-for="(m, key) in media" :key="key" class="flex flex-wrap items-center gap-3">
                            <div class="h-16 w-24 shrink-0 overflow-hidden rounded-lg border border-line bg-surface">
                                <video v-if="m.video && m.url" :src="m.url" muted class="h-full w-full object-cover" />
                                <img v-else-if="m.url" :src="m.url" alt="" class="h-full w-full object-cover" :class="key === 'logo' ? 'object-contain p-1' : ''" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium">{{ mediaLabels[key][0] }} <span v-if="!m.custom && key !== 'logo'" class="text-xs text-ink-muted">(padrão)</span></p>
                                <p class="text-xs text-ink-muted">{{ mediaLabels[key][1] }}</p>
                            </div>
                            <label class="btn-ghost cursor-pointer py-1.5">
                                {{ uploading === key ? 'Enviando…' : 'Trocar' }}
                                <input type="file" class="sr-only" :accept="m.video ? 'video/mp4,video/webm' : 'image/jpeg,image/png,image/webp'" :disabled="!!uploading" @change="upload(key, $event)" />
                            </label>
                            <button v-if="m.custom" type="button" class="btn-ghost py-1.5" @click="resetMedia(key)">{{ key === 'logo' ? 'Remover' : 'Padrão' }}</button>
                        </li>
                    </ul>
                    <p v-if="form.errors.file || $page.props.errors?.file" class="mt-3 text-sm text-danger">{{ $page.props.errors.file }}</p>
                </section>
            </div>
        </div>

        <div class="mt-6 flex justify-end">
            <button type="button" class="btn-primary" :disabled="form.processing" @click="save">Salvar alterações</button>
        </div>
    </PainelLayout>
</template>
