<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Modal from '../../../components/Modal.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { money } from '../../../composables/format';

const props = defineProps({
    plans: { type: Array, required: true },
    subscriptions: { type: Array, required: true },
    services: { type: Array, required: true },
    customers: { type: Array, required: true },
    shopUrl: { type: String, required: true },
});

const editingId = ref(null);
const open = ref(false);
const form = useForm({
    name: '', description: '', price: '', period_days: 30, vault_access: true,
    credits: 0, credit_validity_days: 0, service_ids: [], is_active: true,
});

function openForm(p = null) {
    form.clearErrors();
    editingId.value = p?.id ?? null;
    form.defaults({
        name: p?.name ?? '',
        description: p?.description ?? '',
        price: p ? (p.priceCents / 100).toFixed(2) : '',
        period_days: p?.periodDays ?? 30,
        vault_access: p?.vaultAccess ?? true,
        credits: p?.credits ?? 0,
        credit_validity_days: p?.creditValidityDays ?? 0,
        service_ids: [...(p?.serviceIds ?? [])],
        is_active: p?.isActive ?? true,
    });
    form.reset();
    open.value = true;
}

function submit() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editingId.value ? form.put(`/painel/vip/${editingId.value}`, options) : form.post('/painel/vip', options);
}

function toggle(p) {
    router.put(`/painel/vip/${p.id}`, {
        name: p.name, description: p.description, price: (p.priceCents / 100).toFixed(2),
        period_days: p.periodDays, vault_access: p.vaultAccess, credits: p.credits,
        credit_validity_days: p.creditValidityDays, service_ids: p.serviceIds, is_active: !p.isActive,
    }, { preserveScroll: true });
}

function destroy(p) {
    if (window.confirm(`Excluir o plano "${p.name}"?`)) {
        router.delete(`/painel/vip/${p.id}`, { preserveScroll: true });
    }
}

function cancel(s) {
    if (window.confirm(`Cancelar o VIP de ${s.customer}? O acesso termina agora.`)) {
        router.post(`/painel/vip/assinaturas/${s.id}/cancelar`, {}, { preserveScroll: true });
    }
}

const grantOpen = ref(false);
const grantForm = useForm({ customer_id: '', vip_plan_id: '' });

function grant() {
    grantForm.post('/painel/vip/conceder', { preserveScroll: true, onSuccess: () => { grantOpen.value = false; grantForm.reset(); } });
}
</script>

<template>
    <Head title="VIP" />

    <PainelLayout title="Planos VIP">
        <template #actions>
            <button type="button" class="btn-ghost" :disabled="!plans.length" @click="grantOpen = true">Liberar VIP</button>
            <button type="button" class="btn-primary" @click="openForm()">+ Novo plano</button>
        </template>

        <p class="mb-4 text-sm text-ink-muted">
            Seus clientes assinam em
            <a :href="shopUrl" target="_blank" rel="noopener" class="underline underline-offset-4">{{ shopUrl }}</a>.
            Trocar de plano encerra o anterior; os créditos que sobraram continuam valendo.
        </p>

        <ul v-if="plans.length" class="grid gap-3 md:grid-cols-2">
            <li v-for="p in plans" :key="p.id" class="card flex flex-col gap-3" :class="p.isActive ? '' : 'opacity-60'">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="font-medium">{{ p.name }}</p>
                        <p class="text-sm text-ink-muted">{{ money(p.priceCents) }} a cada {{ p.periodDays }} dias</p>
                        <p class="text-xs text-ink-muted">
                            {{ p.vaultAccess ? 'Packs VIP' : 'Sem packs' }} ·
                            {{ p.credits ? `${p.credits} crédito(s) incluídos` : 'sem créditos' }}
                        </p>
                    </div>
                    <span class="text-xs text-ink-muted">{{ p.activeMembers }} ativo(s)</span>
                </div>
                <div class="mt-auto flex flex-wrap gap-2">
                    <button type="button" class="btn-ghost py-1.5" @click="openForm(p)">Editar</button>
                    <button type="button" class="btn-ghost py-1.5" @click="toggle(p)">{{ p.isActive ? 'Desativar' : 'Ativar' }}</button>
                    <button type="button" class="btn-danger py-1.5" @click="destroy(p)">Excluir</button>
                </div>
            </li>
        </ul>
        <p v-else class="card text-center text-ink-muted">Nenhum plano VIP ainda.</p>

        <section class="card mt-6" aria-labelledby="assinantes">
            <h2 id="assinantes" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Assinantes</h2>
            <div v-if="subscriptions.length" class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs uppercase tracking-wider text-ink-muted">
                        <tr>
                            <th scope="col" class="py-2 pr-4 font-semibold">Cliente</th>
                            <th scope="col" class="py-2 pr-4 font-semibold">Plano</th>
                            <th scope="col" class="py-2 pr-4 font-semibold">Período</th>
                            <th scope="col" class="py-2 pr-4 font-semibold">Situação</th>
                            <th scope="col" class="py-2"><span class="sr-only">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="s in subscriptions" :key="s.id">
                            <td class="py-2 pr-4"><a :href="`/painel/clientes/${s.customerId}`" class="underline-offset-4 hover:underline">{{ s.customer }}</a></td>
                            <td class="py-2 pr-4">{{ s.plan }} <span class="text-xs text-ink-muted">· {{ s.origin }}</span></td>
                            <td class="py-2 pr-4 whitespace-nowrap">{{ s.startedAt }} – {{ s.expiresAt }}</td>
                            <td class="py-2 pr-4"><StatusBadge :tone="s.tone" :label="s.statusLabel" /></td>
                            <td class="py-2 text-right">
                                <button v-if="s.canCancel" type="button" class="text-sm text-danger underline-offset-4 hover:underline" @click="cancel(s)">Cancelar</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="text-sm text-ink-muted">Nenhum assinante ainda.</p>
        </section>

        <Modal :open="open" :title="editingId ? 'Editar plano' : 'Novo plano VIP'" @close="open = false">
            <form class="space-y-4" @submit.prevent="submit">
                <Field id="v-nome" label="Nome" :error="form.errors.name" v-slot="{ describedby, invalid }">
                    <input id="v-nome" v-model="form.name" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>
                <div class="grid grid-cols-2 gap-3">
                    <Field id="v-preco" label="Preço (R$)" :error="form.errors.price" v-slot="{ describedby, invalid }">
                        <input id="v-preco" v-model="form.price" type="number" min="1" step="0.01" inputmode="decimal" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                    <Field id="v-periodo" label="Período (dias)" :error="form.errors.period_days" v-slot="{ describedby, invalid }">
                        <input id="v-periodo" v-model="form.period_days" type="number" min="1" max="730" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                    <Field id="v-creditos" label="Créditos incluídos (h)" :error="form.errors.credits" v-slot="{ describedby, invalid }">
                        <input id="v-creditos" v-model="form.credits" type="number" min="0" max="500" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                    <Field id="v-validade" label="Validade dos créditos" hint="0 = até o fim do período" :error="form.errors.credit_validity_days" v-slot="{ describedby, invalid }">
                        <input id="v-validade" v-model="form.credit_validity_days" type="number" min="0" max="3650" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                </div>
                <fieldset v-if="Number(form.credits) > 0" class="space-y-1">
                    <legend class="text-sm font-medium">Créditos valem para</legend>
                    <p class="text-xs text-ink-muted">Nenhum marcado = todos os serviços.</p>
                    <label v-for="s in services" :key="s.id" class="flex items-center gap-2 text-sm">
                        <input v-model="form.service_ids" type="checkbox" :value="s.id" class="accent-[var(--mbp-accent)]" />
                        {{ s.name }}
                    </label>
                </fieldset>
                <Field id="v-desc" label="Descrição" :error="form.errors.description" v-slot="{ describedby }">
                    <textarea id="v-desc" v-model="form.description" rows="2" class="input" :aria-describedby="describedby" />
                </Field>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.vault_access" type="checkbox" class="accent-[var(--mbp-accent)]" />
                    Dá acesso aos packs marcados como "Só para VIP"
                </label>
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

        <Modal :open="grantOpen" title="Liberar VIP" @close="grantOpen = false">
            <form class="space-y-4" @submit.prevent="grant">
                <p class="text-sm text-ink-muted">Libera o plano na hora, sem cobrança, com os créditos incluídos.</p>
                <Field id="gv-cliente" label="Cliente" :error="grantForm.errors.customer_id" v-slot="{ describedby, invalid }">
                    <select id="gv-cliente" v-model="grantForm.customer_id" class="input" required :aria-invalid="invalid" :aria-describedby="describedby">
                        <option value="" disabled>Escolha…</option>
                        <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}{{ c.email ? ` · ${c.email}` : '' }}</option>
                    </select>
                </Field>
                <Field id="gv-plano" label="Plano" :error="grantForm.errors.vip_plan_id" v-slot="{ describedby, invalid }">
                    <select id="gv-plano" v-model="grantForm.vip_plan_id" class="input" required :aria-invalid="invalid" :aria-describedby="describedby">
                        <option value="" disabled>Escolha…</option>
                        <option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </Field>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="grantOpen = false">Cancelar</button>
                    <button type="submit" class="btn-primary" :disabled="grantForm.processing">Liberar</button>
                </div>
            </form>
        </Modal>
    </PainelLayout>
</template>
