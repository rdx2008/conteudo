<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Modal from '../../../components/Modal.vue';
import Field from '../../../components/Field.vue';
import { money } from '../../../composables/format';

const props = defineProps({
    packages: { type: Array, required: true },
    sales: { type: Array, required: true },
    services: { type: Array, required: true },
    customers: { type: Array, required: true },
    shopUrl: { type: String, required: true },
});

const editingId = ref(null);
const open = ref(false);
const form = useForm({ name: '', description: '', credits: 5, price: '', validity_days: 90, service_ids: [], is_active: true });

function openForm(p = null) {
    form.clearErrors();
    editingId.value = p?.id ?? null;
    form.defaults({
        name: p?.name ?? '',
        description: p?.description ?? '',
        credits: p?.credits ?? 5,
        price: p ? (p.priceCents / 100).toFixed(2) : '',
        validity_days: p?.validityDays ?? 90,
        service_ids: [...(p?.serviceIds ?? [])],
        is_active: p?.isActive ?? true,
    });
    form.reset();
    open.value = true;
}

function submit() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editingId.value ? form.put(`/painel/pacotes/${editingId.value}`, options) : form.post('/painel/pacotes', options);
}

function toggle(p) {
    router.put(`/painel/pacotes/${p.id}`, {
        name: p.name,
        description: p.description,
        credits: p.credits,
        price: (p.priceCents / 100).toFixed(2),
        validity_days: p.validityDays,
        service_ids: p.serviceIds,
        is_active: !p.isActive,
    }, { preserveScroll: true });
}

function destroy(p) {
    if (window.confirm(`Excluir o pacote "${p.name}"?`)) {
        router.delete(`/painel/pacotes/${p.id}`, { preserveScroll: true });
    }
}

const serviceName = (id) => props.services.find((s) => s.id === id)?.name ?? '';

/* Concessão manual */
const grantOpen = ref(false);
const grantForm = useForm({ customer_id: '', package_id: '' });

function grant() {
    grantForm.post('/painel/pacotes/conceder', { preserveScroll: true, onSuccess: () => { grantOpen.value = false; grantForm.reset(); } });
}
</script>

<template>
    <Head title="Pacotes" />

    <PainelLayout title="Pacotes de crédito">
        <template #actions>
            <button type="button" class="btn-ghost" @click="grantOpen = true" :disabled="!packages.length">Conceder a cliente</button>
            <button type="button" class="btn-primary" @click="openForm()">+ Novo pacote</button>
        </template>

        <p class="mb-4 text-sm text-ink-muted">
            Cada crédito vale 1 hora. O cliente compra em
            <a :href="shopUrl" target="_blank" rel="noopener" class="underline underline-offset-4">{{ shopUrl }}</a>
            e usa ao agendar, entrando na conta dele.
        </p>

        <ul v-if="packages.length" class="grid gap-3 md:grid-cols-2">
            <li v-for="p in packages" :key="p.id" class="card flex flex-col gap-3" :class="p.isActive ? '' : 'opacity-60'">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="font-medium">{{ p.name }}</p>
                        <p class="text-sm text-ink-muted">
                            {{ p.credits }} {{ p.credits === 1 ? 'crédito' : 'créditos' }} · {{ money(p.priceCents) }} ·
                            {{ p.validityDays ? `vale ${p.validityDays} dias` : 'sem validade' }}
                        </p>
                        <p v-if="p.serviceIds.length" class="text-xs text-ink-muted">Só para: {{ p.serviceIds.map(serviceName).join(', ') }}</p>
                    </div>
                    <span class="text-xs text-ink-muted">{{ p.sales }} vendido(s)</span>
                </div>
                <div class="mt-auto flex flex-wrap gap-2">
                    <button type="button" class="btn-ghost py-1.5" @click="openForm(p)">Editar</button>
                    <button type="button" class="btn-ghost py-1.5" @click="toggle(p)">{{ p.isActive ? 'Desativar' : 'Ativar' }}</button>
                    <button type="button" class="btn-danger py-1.5" @click="destroy(p)">Excluir</button>
                </div>
            </li>
        </ul>
        <p v-else class="card text-center text-ink-muted">Nenhum pacote ainda. Crie o primeiro, por exemplo "5 horas por R$ 600".</p>

        <section class="card mt-6" aria-labelledby="vendas">
            <h2 id="vendas" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Últimas vendas e concessões</h2>
            <div v-if="sales.length" class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs uppercase tracking-wider text-ink-muted">
                        <tr>
                            <th scope="col" class="py-2 pr-4 font-semibold">Quando</th>
                            <th scope="col" class="py-2 pr-4 font-semibold">Cliente</th>
                            <th scope="col" class="py-2 pr-4 font-semibold">Pacote</th>
                            <th scope="col" class="py-2 font-semibold">Validade</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="s in sales" :key="s.id">
                            <td class="py-2 pr-4 whitespace-nowrap">{{ s.createdAt }}</td>
                            <td class="py-2 pr-4"><a :href="`/painel/clientes/${s.customerId}`" class="underline-offset-4 hover:underline">{{ s.customer }}</a></td>
                            <td class="py-2 pr-4">{{ s.package }} <span class="text-xs text-ink-muted">· {{ s.origin }}</span></td>
                            <td class="py-2">{{ s.expiresAt ?? 'sem validade' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="text-sm text-ink-muted">Nenhuma venda ainda.</p>
        </section>

        <Modal :open="open" :title="editingId ? 'Editar pacote' : 'Novo pacote'" @close="open = false">
            <form class="space-y-4" @submit.prevent="submit">
                <Field id="p-nome" label="Nome" :error="form.errors.name" v-slot="{ describedby, invalid }">
                    <input id="p-nome" v-model="form.name" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>
                <div class="grid grid-cols-3 gap-3">
                    <Field id="p-creditos" label="Créditos (h)" :error="form.errors.credits" v-slot="{ describedby, invalid }">
                        <input id="p-creditos" v-model="form.credits" type="number" min="1" max="500" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                    <Field id="p-preco" label="Preço (R$)" :error="form.errors.price" v-slot="{ describedby, invalid }">
                        <input id="p-preco" v-model="form.price" type="number" min="1" step="0.01" inputmode="decimal" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                    <Field id="p-validade" label="Validade (dias)" hint="0 = sem prazo" :error="form.errors.validity_days" v-slot="{ describedby, invalid }">
                        <input id="p-validade" v-model="form.validity_days" type="number" min="0" max="3650" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                </div>
                <fieldset class="space-y-1">
                    <legend class="text-sm font-medium">Vale para</legend>
                    <p class="text-xs text-ink-muted">Nenhum marcado = todos os serviços.</p>
                    <label v-for="s in services" :key="s.id" class="flex items-center gap-2 text-sm">
                        <input v-model="form.service_ids" type="checkbox" :value="s.id" class="accent-[var(--mbp-accent)]" />
                        {{ s.name }}
                    </label>
                </fieldset>
                <Field id="p-desc" label="Descrição" :error="form.errors.description" v-slot="{ describedby }">
                    <textarea id="p-desc" v-model="form.description" rows="2" class="input" :aria-describedby="describedby" />
                </Field>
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

        <Modal :open="grantOpen" title="Conceder pacote" @close="grantOpen = false">
            <form class="space-y-4" @submit.prevent="grant">
                <p class="text-sm text-ink-muted">Os créditos entram na carteira do cliente na hora, sem cobrança (ex.: pagamento em dinheiro).</p>
                <Field id="g-cliente" label="Cliente" :error="grantForm.errors.customer_id" v-slot="{ describedby, invalid }">
                    <select id="g-cliente" v-model="grantForm.customer_id" class="input" required :aria-invalid="invalid" :aria-describedby="describedby">
                        <option value="" disabled>Escolha…</option>
                        <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}{{ c.email ? ` · ${c.email}` : '' }}</option>
                    </select>
                </Field>
                <Field id="g-pacote" label="Pacote" :error="grantForm.errors.package_id" v-slot="{ describedby, invalid }">
                    <select id="g-pacote" v-model="grantForm.package_id" class="input" required :aria-invalid="invalid" :aria-describedby="describedby">
                        <option value="" disabled>Escolha…</option>
                        <option v-for="p in packages" :key="p.id" :value="p.id">{{ p.name }} · {{ p.credits }} crédito(s)</option>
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
