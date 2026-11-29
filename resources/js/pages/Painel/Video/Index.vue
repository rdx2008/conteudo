<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Modal from '../../../components/Modal.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { money } from '../../../composables/format';

const props = defineProps({
    configured: { type: Boolean, required: true },
    packs: { type: Array, required: true },
    upcoming: { type: Array, required: true },
    recent: { type: Array, required: true },
    sales: { type: Array, required: true },
    customers: { type: Array, required: true },
    shopUrl: { type: String, required: true },
});

const editingId = ref(null);
const open = ref(false);
const form = useForm({ name: '', minutes: 60, price: '', validity_days: 90, is_active: true });

function openForm(p = null) {
    form.clearErrors();
    editingId.value = p?.id ?? null;
    form.defaults({
        name: p?.name ?? '',
        minutes: p?.minutes ?? 60,
        price: p ? (p.priceCents / 100).toFixed(2) : '',
        validity_days: p?.validityDays ?? 90,
        is_active: p?.isActive ?? true,
    });
    form.reset();
    open.value = true;
}

function submit() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editingId.value ? form.put(`/painel/video/pacotes/${editingId.value}`, options) : form.post('/painel/video/pacotes', options);
}

function toggle(p) {
    router.put(`/painel/video/pacotes/${p.id}`, {
        name: p.name, minutes: p.minutes, price: (p.priceCents / 100).toFixed(2), validity_days: p.validityDays, is_active: !p.isActive,
    }, { preserveScroll: true });
}

function destroy(p) {
    if (window.confirm(`Excluir o pacote "${p.name}"?`)) router.delete(`/painel/video/pacotes/${p.id}`, { preserveScroll: true });
}

const grantOpen = ref(false);
const grantForm = useForm({ customer_id: '', video_pack_id: '' });
const grant = () => grantForm.post('/painel/video/conceder', { preserveScroll: true, onSuccess: () => { grantOpen.value = false; grantForm.reset(); } });
</script>

<template>
    <Head title="Vídeo chamada" />

    <PainelLayout title="Vídeo chamada">
        <template #actions>
            <button type="button" class="btn-ghost" :disabled="!packs.length" @click="grantOpen = true">Conceder minutos</button>
            <button type="button" class="btn-primary" @click="openForm()">+ Pacote de minutos</button>
        </template>

        <div v-if="!configured" class="mb-4 rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm" role="alert">
            O servidor de vídeo não está configurado. Fale com a agência.
        </div>

        <p class="mb-4 text-sm text-ink-muted">
            Marque um serviço como <strong>vídeo chamada</strong> (15 ou 30 min) em Serviços. Seus clientes compram minutos em
            <a :href="shopUrl" target="_blank" rel="noopener" class="underline underline-offset-4">{{ shopUrl }}</a>
            e agendam com eles. A cobrança é em blocos de 15 minutos fechados.
        </p>

        <section class="card mb-6" aria-labelledby="proximas">
            <h2 id="proximas" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Próximas sessões</h2>
            <ul v-if="upcoming.length" class="divide-y divide-line">
                <li v-for="s in upcoming" :key="s.id" class="flex flex-wrap items-center gap-3 py-3">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium">{{ s.customer }} · {{ s.service }}</p>
                        <p class="text-sm text-ink-muted">{{ s.when }} · {{ s.duration }} min · agendamento {{ s.bookingStatus.toLowerCase() }}</p>
                    </div>
                    <StatusBadge :tone="s.tone" :label="s.statusLabel" />
                    <a :href="s.roomUrl" target="_blank" rel="noopener" class="btn-primary py-1.5">Abrir sala</a>
                </li>
            </ul>
            <p v-else class="text-sm text-ink-muted">Nenhuma sessão agendada.</p>
        </section>

        <div class="grid gap-6 xl:grid-cols-2">
            <section class="card" aria-labelledby="pacotes">
                <h2 id="pacotes" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Pacotes de minutos</h2>
                <ul v-if="packs.length" class="divide-y divide-line">
                    <li v-for="p in packs" :key="p.id" class="flex flex-wrap items-center gap-2 py-3" :class="p.isActive ? '' : 'opacity-60'">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ p.name }}</p>
                            <p class="text-sm text-ink-muted">{{ p.minutes }} min · {{ money(p.priceCents) }} · {{ p.validityDays ? `vale ${p.validityDays} dias` : 'sem validade' }}</p>
                        </div>
                        <button type="button" class="btn-ghost py-1.5" @click="openForm(p)">Editar</button>
                        <button type="button" class="btn-ghost py-1.5" @click="toggle(p)">{{ p.isActive ? 'Desativar' : 'Ativar' }}</button>
                        <button type="button" class="btn-danger py-1.5" @click="destroy(p)">Excluir</button>
                    </li>
                </ul>
                <p v-else class="text-sm text-ink-muted">Nenhum pacote ainda, por exemplo "60 minutos por R$ 200".</p>
            </section>

            <section class="card" aria-labelledby="historico">
                <h2 id="historico" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Sessões encerradas</h2>
                <ul v-if="recent.length" class="divide-y divide-line text-sm">
                    <li v-for="s in recent" :key="s.id" class="flex flex-wrap items-center gap-2 py-2">
                        <span class="min-w-0 flex-1">
                            {{ s.customer }} · {{ s.when }}
                            <span class="block text-xs text-ink-muted">{{ s.consumed }} min cobrados · {{ s.refunded }} devolvidos</span>
                        </span>
                        <StatusBadge :tone="s.tone" :label="s.statusLabel" />
                    </li>
                </ul>
                <p v-else class="text-sm text-ink-muted">Nenhuma sessão encerrada ainda.</p>
            </section>
        </div>

        <section v-if="sales.length" class="card mt-6" aria-labelledby="vendas">
            <h2 id="vendas" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Vendas de minutos</h2>
            <ul class="divide-y divide-line text-sm">
                <li v-for="s in sales" :key="s.id" class="flex justify-between py-2">
                    <span>{{ s.customer }} · {{ s.pack }} ({{ s.minutes }} min) <span class="text-xs text-ink-muted">· {{ s.origin }}</span></span>
                    <span class="text-ink-muted">{{ s.at }}</span>
                </li>
            </ul>
        </section>

        <Modal :open="open" :title="editingId ? 'Editar pacote' : 'Novo pacote de minutos'" @close="open = false">
            <form class="space-y-4" @submit.prevent="submit">
                <Field id="vp-nome" label="Nome" :error="form.errors.name" v-slot="{ describedby, invalid }">
                    <input id="vp-nome" v-model="form.name" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>
                <div class="grid grid-cols-3 gap-3">
                    <Field id="vp-min" label="Minutos" :error="form.errors.minutes" v-slot="{ describedby, invalid }">
                        <input id="vp-min" v-model="form.minutes" type="number" min="15" step="15" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                    <Field id="vp-preco" label="Preço (R$)" :error="form.errors.price" v-slot="{ describedby, invalid }">
                        <input id="vp-preco" v-model="form.price" type="number" min="1" step="0.01" inputmode="decimal" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                    <Field id="vp-val" label="Validade (dias)" hint="0 = sem prazo" :error="form.errors.validity_days" v-slot="{ describedby, invalid }">
                        <input id="vp-val" v-model="form.validity_days" type="number" min="0" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.is_active" type="checkbox" class="accent-[var(--mbp-accent)]" />
                    À venda no site
                </label>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="open = false">Cancelar</button>
                    <button type="submit" class="btn-primary" :disabled="form.processing">Salvar</button>
                </div>
            </form>
        </Modal>

        <Modal :open="grantOpen" title="Conceder minutos" @close="grantOpen = false">
            <form class="space-y-4" @submit.prevent="grant">
                <Field id="vg-cliente" label="Cliente" :error="grantForm.errors.customer_id" v-slot="{ describedby, invalid }">
                    <select id="vg-cliente" v-model="grantForm.customer_id" class="input" required :aria-invalid="invalid" :aria-describedby="describedby">
                        <option value="" disabled>Escolha…</option>
                        <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}{{ c.email ? ` · ${c.email}` : '' }}</option>
                    </select>
                </Field>
                <Field id="vg-pacote" label="Pacote" :error="grantForm.errors.video_pack_id" v-slot="{ describedby, invalid }">
                    <select id="vg-pacote" v-model="grantForm.video_pack_id" class="input" required :aria-invalid="invalid" :aria-describedby="describedby">
                        <option value="" disabled>Escolha…</option>
                        <option v-for="p in packs" :key="p.id" :value="p.id">{{ p.name }} · {{ p.minutes }} min</option>
                    </select>
                </Field>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="grantOpen = false">Cancelar</button>
                    <button type="submit" class="btn-primary" :disabled="grantForm.processing">Conceder</button>
                </div>
            </form>
        </Modal>
    </PainelLayout>
</template>
