<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';

const props = defineProps({
    listing: { type: Object, required: true },
    types: { type: Array, required: true },
    reviews: { type: Array, required: true },
    locations: { type: Object, required: true },
    payments: { type: Object, required: true },
    maxPhotos: { type: Number, required: true },
    maxVideos: { type: Number, required: true },
    maxPrices: { type: Number, required: true },
    maxSpecs: { type: Number, required: true },
    availableHours: { type: Number, required: true },
    boost: { type: Object, required: true },
    verification: { type: Object, required: true },
    moderated: { type: Boolean, required: true },
});

const form = useForm({
    title: props.listing.title,
    tagline: props.listing.tagline,
    description: props.listing.description,
    city: props.listing.city,
    state: props.listing.state,
    neighborhood: props.listing.neighborhood,
    types: [...props.listing.types],
    prices: props.listing.prices.map((p) => ({ ...p })),
    specs: props.listing.specs.map((s) => ({ ...s })),
    service_locations: [...props.listing.serviceLocations],
    payment_methods: [...props.listing.paymentMethods],
});
const save = () => form.put('/painel/anuncio', { preserveScroll: true });

const addPrice = () => form.prices.push({ label: '', price: '' });
const addSpec = () => form.specs.push({ label: '', value: '' });
const specSuggestions = ['Formação', 'Experiência', 'Idiomas', 'Estacionamento', 'Ambiente', 'Acessibilidade'];
function rowError(list, i, key) {
    return form.errors[`${list}.${i}.${key}`];
}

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
function removeVideo(i) {
    if (window.confirm('Remover este vídeo?')) router.delete(`/painel/anuncio/videos/${i}`, { preserveScroll: true });
}

const verifyForm = useForm({ document: null, selfie: null });
const sendVerification = () => verifyForm.post('/painel/anuncio/verificacao', { forceFormData: true, preserveScroll: true, onSuccess: () => verifyForm.reset() });

const buying = ref(null);
function buyBoost(plan) {
    buying.value = plan.id;
    router.post('/painel/anuncio/destaque', { plan: plan.id }, { onFinish: () => { buying.value = null; } });
}

const setAvailable = (on) => router.post('/painel/anuncio/disponivel', { on }, { preserveScroll: true });
const setMap = (on) => router.post('/painel/anuncio/mapa', { on }, { preserveScroll: true });

const publish = () => router.post('/painel/anuncio/publicar', {}, { preserveScroll: true });
function unpublish() {
    if (window.confirm('Tirar o anúncio do ar? Ele só volta quando você publicar de novo.')) router.post('/painel/anuncio/despublicar', {}, { preserveScroll: true });
}

const states = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];
const money = (cents) => (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
</script>

<template>
    <Head title="Meu anúncio" />

    <PainelLayout title="Meu anúncio">
        <template #actions>
            <Link href="/painel/anuncio/desempenho" class="btn-ghost">Desempenho</Link>
            <a v-if="listing.status === 'published'" :href="listing.publicUrl" target="_blank" rel="noopener" class="btn-ghost">Ver anúncio ↗</a>
            <button v-if="listing.status === 'published' || listing.status === 'pending'" type="button" class="btn-ghost" @click="unpublish">Despublicar</button>
            <button v-else type="button" class="btn-primary" @click="publish">{{ moderated ? 'Enviar para análise' : 'Publicar' }}</button>
        </template>

        <section class="card mb-6 flex flex-wrap items-center gap-6" aria-label="Situação">
            <div class="flex flex-wrap items-center gap-2">
                <StatusBadge :tone="listing.tone" :label="listing.statusLabel" />
                <span v-if="listing.verified" class="rounded-full bg-success/10 px-2.5 py-0.5 text-xs font-medium text-success">✓ Verificada</span>
                <span v-if="listing.autoHidden" class="text-xs text-danger">Oculto enquanto a assinatura estiver suspensa</span>
            </div>
            <div><p class="text-2xl font-semibold tabular-nums">{{ listing.views }}</p><p class="text-xs text-ink-muted">visualizações</p></div>
            <div><p class="text-2xl font-semibold tabular-nums">{{ listing.bookingClicks }}</p><p class="text-xs text-ink-muted">cliques em Agendar</p></div>
            <div><p class="text-2xl font-semibold tabular-nums">{{ listing.whatsappClicks }}</p><p class="text-xs text-ink-muted">cliques no WhatsApp</p></div>
            <div><p class="text-2xl font-semibold tabular-nums">{{ listing.ratingCount ? listing.rating.toFixed(1).replace('.', ',') : '—' }}</p><p class="text-xs text-ink-muted">{{ listing.ratingCount }} avaliações</p></div>

            <div class="ml-auto flex items-center gap-3">
                <template v-if="listing.availableUntil">
                    <span class="flex items-center gap-2 text-sm font-medium text-success"><span class="h-2 w-2 rounded-full bg-success" aria-hidden="true"></span>Disponível até {{ listing.availableUntil }}</span>
                    <button type="button" class="btn-ghost py-1.5" @click="setAvailable(false)">Encerrar</button>
                </template>
                <button v-else type="button" class="btn-ghost py-1.5" :title="`Mostra o selo Disponível agora por ${availableHours} horas`" @click="setAvailable(true)">Estou disponível agora</button>
            </div>

            <div class="flex w-full flex-wrap items-center gap-3 rounded-xl border border-line px-4 py-3">
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold">Aparecer no mapa "Perto de mim"</p>
                    <p class="text-xs text-ink-muted">
                        Clientes veem quem está perto. Por segurança, mostramos só o <strong>centro do seu bairro</strong> e a distância em faixas (até 2 km, até 5 km…), nunca o seu endereço.
                        <template v-if="!listing.neighborhood"> Informe o bairro abaixo para aparecer no bairro certo; sem ele, aparece no centro da cidade.</template>
                    </p>
                </div>
                <button
                    type="button"
                    :class="listing.showOnMap ? 'btn-ghost' : 'btn-primary'"
                    class="py-1.5"
                    :aria-pressed="listing.showOnMap"
                    @click="setMap(!listing.showOnMap)"
                >
                    {{ listing.showOnMap ? 'Sair do mapa' : 'Aparecer no mapa' }}
                </button>
            </div>

            <p v-if="listing.rejectionReason" class="w-full text-sm text-danger">Motivo da recusa: {{ listing.rejectionReason }}</p>
            <p v-if="$page.props.errors?.listing" class="w-full text-sm text-danger">{{ $page.props.errors.listing }}</p>
        </section>

        <section class="card mb-6" aria-labelledby="destaque">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="max-w-xl">
                    <h2 id="destaque" class="text-sm font-semibold uppercase tracking-widest text-accent">✦ Destaque nos anúncios</h2>
                    <p class="mt-1 text-sm text-ink-muted">Seu anúncio sobe para o início da lista, ganha o selo Destaque e aparece primeiro nos círculos do topo da sua cidade. Destaques seguidos se somam.</p>
                </div>
                <p v-if="boost.active" class="rounded-full bg-success/10 px-3 py-1 text-sm font-medium text-success">✦ Em destaque até {{ boost.until }}</p>
            </div>

            <p v-if="$page.props.errors?.boost" class="mt-3 text-sm text-danger">{{ $page.props.errors.boost }}</p>
            <p v-if="!boost.canBuy" class="mt-3 text-sm text-ink-muted">Publique o anúncio para poder contratar destaque.</p>

            <ul v-else class="mt-4 grid gap-3 sm:grid-cols-3">
                <li v-for="p in boost.plans" :key="p.id" class="rounded-xl border border-line p-4">
                    <p class="text-sm font-medium">{{ p.name }}</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">{{ money(p.priceCents) }}</p>
                    <p class="text-xs text-ink-muted">{{ p.days }} dias · {{ money(Math.round(p.priceCents / p.days)) }} por dia</p>
                    <button type="button" class="btn-primary mt-3 w-full" :disabled="buying !== null" @click="buyBoost(p)">{{ buying === p.id ? 'Abrindo…' : 'Contratar' }}</button>
                </li>
                <li v-if="!boost.plans.length" class="text-sm text-ink-muted">Nenhum plano de destaque disponível no momento.</li>
            </ul>

            <p v-if="boost.pendingPayUrl" class="mt-4 text-sm">Você tem um destaque aguardando pagamento. <a :href="boost.pendingPayUrl" class="text-accent underline underline-offset-4">Pagar agora</a></p>
        </section>

        <section class="card mb-6" aria-labelledby="verif">
            <h2 id="verif" class="text-sm font-semibold uppercase tracking-widest text-accent">Verificação do perfil</h2>

            <p v-if="verification.verified" class="mt-2 text-sm font-medium text-success">✓ Seu perfil está verificado. O selo aparece no anúncio.</p>
            <template v-else>
                <p class="mt-1 max-w-2xl text-sm text-ink-muted">O selo de verificada aumenta a confiança de quem visita e deixa você entre os primeiros nos filtros. Envie uma foto de um documento com foto e uma selfie segurando o mesmo documento. A equipe confere e <strong>apaga os arquivos assim que decidir</strong>; eles não aparecem para ninguém além da equipe.</p>

                <p v-if="verification.status === 'pending'" class="mt-3 rounded-lg bg-surface p-3 text-sm">⏳ Pedido em análise. Você será avisada aqui.</p>
                <p v-if="verification.status === 'rejected'" class="mt-3 rounded-lg border border-danger/40 p-3 text-sm text-danger">Pedido recusado: {{ verification.reason }}. Você pode enviar de novo.</p>
                <p v-if="$page.props.errors?.verification" class="mt-3 text-sm text-danger">{{ $page.props.errors.verification }}</p>

                <form v-if="verification.canSubmit" class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="sendVerification">
                    <Field id="v-doc" label="Documento com foto" hint="RG ou CNH, aberto e legível. JPG, PNG ou WebP." :error="verifyForm.errors.document" v-slot="{ describedby }">
                        <input id="v-doc" type="file" accept="image/jpeg,image/png,image/webp" class="input" required :aria-describedby="describedby" @input="verifyForm.document = $event.target.files[0]" />
                    </Field>
                    <Field id="v-selfie" label="Selfie segurando o documento" hint="Rosto e documento aparecendo juntos." :error="verifyForm.errors.selfie" v-slot="{ describedby }">
                        <input id="v-selfie" type="file" accept="image/jpeg,image/png,image/webp" class="input" required :aria-describedby="describedby" @input="verifyForm.selfie = $event.target.files[0]" />
                    </Field>
                    <div class="sm:col-span-2">
                        <button type="submit" class="btn-primary" :disabled="verifyForm.processing">{{ verifyForm.processing ? 'Enviando…' : 'Enviar para verificação' }}</button>
                    </div>
                </form>
            </template>
        </section>

        <form class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]" @submit.prevent="save">
            <section class="card min-w-0 space-y-4" aria-labelledby="dados">
                <h2 id="dados" class="text-sm font-semibold uppercase tracking-widest text-accent">Dados do anúncio</h2>
                <Field id="d-title" label="Nome no anúncio" :error="form.errors.title" v-slot="{ describedby }">
                    <input id="d-title" v-model="form.title" type="text" maxlength="120" class="input" required :aria-describedby="describedby" />
                </Field>
                <Field id="d-tagline" label="Chamada (opcional)" hint="Frase curta que aparece abaixo do nome." :error="form.errors.tagline" v-slot="{ describedby }">
                    <input id="d-tagline" v-model="form.tagline" type="text" maxlength="160" class="input" :aria-describedby="describedby" />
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
                <Field id="d-desc" label="Apresentação" hint="Linha em branco separa parágrafos." :error="form.errors.description" v-slot="{ describedby }">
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
                <fieldset>
                    <legend class="mb-2 text-sm font-medium">Onde atende</legend>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="(label, key) in locations" :key="key" class="flex cursor-pointer items-center gap-2 rounded-full border px-3 py-1.5 text-sm" :class="form.service_locations.includes(key) ? 'border-accent' : 'border-line'">
                            <input v-model="form.service_locations" type="checkbox" :value="key" class="accent-[var(--mbp-accent)]" />
                            {{ label }}
                        </label>
                    </div>
                </fieldset>
                <fieldset>
                    <legend class="mb-2 text-sm font-medium">Formas de pagamento</legend>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="(label, key) in payments" :key="key" class="flex cursor-pointer items-center gap-2 rounded-full border px-3 py-1.5 text-sm" :class="form.payment_methods.includes(key) ? 'border-accent' : 'border-line'">
                            <input v-model="form.payment_methods" type="checkbox" :value="key" class="accent-[var(--mbp-accent)]" />
                            {{ label }}
                        </label>
                    </div>
                </fieldset>
            </section>

            <div class="min-w-0 space-y-6">
                <section class="card" aria-labelledby="valores">
                    <h2 id="valores" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Valores</h2>
                    <p class="mb-3 text-xs text-ink-muted">Sem tabela própria, o anúncio mostra os serviços ativos da sua agenda.</p>
                    <ul v-if="!form.prices.length && listing.servicePrices.length" class="mb-3 space-y-1 rounded-lg bg-surface p-3 text-sm">
                        <li v-for="p in listing.servicePrices" :key="p.label" class="flex justify-between gap-4"><span class="text-ink-muted">{{ p.label }}</span><span class="font-medium tabular-nums">{{ money(p.cents) }}</span></li>
                    </ul>
                    <ul class="space-y-2">
                        <li v-for="(p, i) in form.prices" :key="i" class="grid grid-cols-[minmax(0,1fr)_7rem_auto] items-start gap-2">
                            <div>
                                <label :for="`p-l-${i}`" class="sr-only">Descrição</label>
                                <input :id="`p-l-${i}`" v-model="p.label" type="text" maxlength="60" class="input" placeholder="Ex.: Relaxante · 1 hora" required />
                                <p v-if="rowError('prices', i, 'label')" class="mt-1 text-xs text-danger">{{ rowError('prices', i, 'label') }}</p>
                            </div>
                            <div>
                                <label :for="`p-v-${i}`" class="sr-only">Valor em reais</label>
                                <input :id="`p-v-${i}`" v-model="p.price" type="text" inputmode="decimal" class="input" placeholder="180,00" required />
                                <p v-if="rowError('prices', i, 'price')" class="mt-1 text-xs text-danger">Use só números, ex.: 180,00</p>
                            </div>
                            <button type="button" class="btn-ghost px-3 py-2" :aria-label="`Remover valor ${i + 1}`" @click="form.prices.splice(i, 1)">✕</button>
                        </li>
                    </ul>
                    <button v-if="form.prices.length < maxPrices" type="button" class="btn-ghost mt-3 py-1.5" @click="addPrice">+ Valor</button>
                </section>

                <section class="card" aria-labelledby="caract">
                    <h2 id="caract" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Características</h2>
                    <p class="mb-3 text-xs text-ink-muted">Informações rápidas do perfil, como formação, experiência e idiomas.</p>
                    <ul class="space-y-2">
                        <li v-for="(s, i) in form.specs" :key="i" class="grid grid-cols-[10rem_minmax(0,1fr)_auto] items-start gap-2">
                            <div>
                                <label :for="`s-l-${i}`" class="sr-only">Característica</label>
                                <input :id="`s-l-${i}`" v-model="s.label" type="text" maxlength="40" class="input" list="spec-suggestions" placeholder="Idiomas" required />
                            </div>
                            <div>
                                <label :for="`s-v-${i}`" class="sr-only">Valor</label>
                                <input :id="`s-v-${i}`" v-model="s.value" type="text" maxlength="60" class="input" placeholder="Português e inglês" required />
                                <p v-if="rowError('specs', i, 'label') || rowError('specs', i, 'value')" class="mt-1 text-xs text-danger">Preencha os dois campos.</p>
                            </div>
                            <button type="button" class="btn-ghost px-3 py-2" :aria-label="`Remover característica ${i + 1}`" @click="form.specs.splice(i, 1)">✕</button>
                        </li>
                    </ul>
                    <datalist id="spec-suggestions"><option v-for="s in specSuggestions" :key="s" :value="s" /></datalist>
                    <button v-if="form.specs.length < maxSpecs" type="button" class="btn-ghost mt-3 py-1.5" @click="addSpec">+ Característica</button>
                </section>

                <div class="flex items-center gap-3">
                    <button type="submit" class="btn-primary" :disabled="form.processing">Salvar anúncio</button>
                    <span v-if="form.isDirty" class="text-xs text-ink-muted">Alterações não salvas</span>
                </div>
            </div>
        </form>

        <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <section class="card min-w-0" aria-labelledby="fotos">
                <h2 id="fotos" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Fotos e vídeos</h2>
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
                <ul class="grid grid-cols-3 gap-2 sm:grid-cols-4">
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

                <p class="mb-2 mt-6 text-sm font-medium">Vídeos ({{ listing.videos.length }}/{{ maxVideos }})</p>
                <ul class="grid grid-cols-2 gap-2">
                    <li v-for="(url, i) in listing.videos" :key="url" class="relative overflow-hidden rounded-lg border border-line bg-black">
                        <video :src="url" class="aspect-[3/4] w-full object-cover" controls preload="metadata" playsinline />
                        <button type="button" class="absolute right-1 top-1 rounded-full bg-black/70 px-2 text-xs text-white" :aria-label="`Remover vídeo ${i + 1}`" @click="removeVideo(i)">✕</button>
                    </li>
                    <li v-if="listing.videos.length < maxVideos">
                        <label class="flex aspect-[3/4] cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-line text-center text-sm text-ink-muted">
                            {{ uploading === 'video' ? 'Enviando…' : '+ Vídeo' }}
                            <span class="text-xs">MP4 ou WebM, até 30 MB</span>
                            <input type="file" class="sr-only" accept="video/mp4,video/webm,video/quicktime" :disabled="!!uploading" @change="upload('/painel/anuncio/videos', 'video', $event)" />
                        </label>
                    </li>
                </ul>
                <p v-if="$page.props.errors?.file" class="mt-2 text-sm text-danger">{{ $page.props.errors.file }}</p>
            </section>

            <section class="card min-w-0" aria-labelledby="aval">
                <h2 id="aval" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Avaliações</h2>
                <p class="mb-4 text-xs text-ink-muted">A cliente recebe o link para avaliar quando o atendimento é concluído. A equipe da agência confere antes de publicar.</p>
                <p v-if="!reviews.length" class="text-sm text-ink-muted">Nenhuma avaliação ainda.</p>
                <ul v-else class="divide-y divide-line">
                    <li v-for="r in reviews" :key="r.id" class="py-3">
                        <div class="flex items-center gap-2 text-sm">
                            <strong>{{ r.author }}</strong>
                            <span class="text-accent" :aria-label="`${r.rating} de 5`">{{ '★'.repeat(r.rating) }}<span class="text-line">{{ '★'.repeat(5 - r.rating) }}</span></span>
                            <span class="text-xs text-ink-muted">{{ r.date }}</span>
                            <span class="ml-auto rounded-full px-2 py-0.5 text-xs" :class="r.approved ? 'bg-success/10 text-success' : 'bg-surface text-ink-muted'">{{ r.status }}</span>
                        </div>
                        <p v-if="r.comment" class="mt-1 text-sm text-ink-muted">{{ r.comment }}</p>
                    </li>
                </ul>
            </section>
        </div>
    </PainelLayout>
</template>
