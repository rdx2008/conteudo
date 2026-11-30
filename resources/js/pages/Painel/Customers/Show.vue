<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Modal from '../../../components/Modal.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { credits, duration } from '../../../composables/format';

const props = defineProps({
    customer: { type: Object, required: true },
    balanceMinutes: { type: Number, required: true },
    bookings: { type: Array, required: true },
    entries: { type: Array, required: true },
});

const base = `/painel/clientes/${props.customer.id}`;

// Dados
const editing = ref(false);
const edit = useForm({
    name: props.customer.name,
    email: props.customer.email ?? '',
    phone: props.customer.phone ?? '',
    notes: props.customer.notes ?? '',
});
function saveEdit() {
    edit.put(base, { preserveScroll: true, onSuccess: () => (editing.value = false) });
}

// Ajuste de crédito
const adjusting = ref(false);
const adjust = useForm({ direction: 'add', hours: 1, extra_minutes: 0, reason: '', expires_in_days: '' });
const adjustMinutes = computed(() => (Number(adjust.hours) * 60 + Number(adjust.extra_minutes)) * (adjust.direction === 'add' ? 1 : -1));
function saveAdjust() {
    adjust
        .transform((d) => ({ minutes: adjustMinutes.value, reason: d.reason, expires_in_days: d.direction === 'add' && d.expires_in_days ? Number(d.expires_in_days) : null }))
        .post(`${base}/creditos`, { preserveScroll: true, onSuccess: () => (adjusting.value = false) });
}

// Bloqueio
const blocking = ref(false);
const block = useForm({ reason: '' });
function toggleBlock() {
    block.post(`${base}/bloqueio`, { preserveScroll: true, onSuccess: () => (blocking.value = false) });
}

// LGPD: excluir ou anonimizar
const erasing = ref(false);
const erase = useForm({ confirm: false });
function doErase() {
    erase.delete(base);
}

const consentSources = { agendamento: 'no agendamento pelo site', compra: 'numa compra pelo site', area_do_cliente: 'na área do cliente' };
</script>

<template>
    <Head :title="customer.name" />

    <PainelLayout>
        <Link href="/painel/clientes" class="text-sm text-ink-muted underline underline-offset-4">← Clientes</Link>

        <div class="mt-3 mb-6 flex flex-wrap items-center gap-3">
            <h1 class="font-display text-4xl font-semibold">{{ customer.name }}</h1>
            <span v-if="customer.isBlocked" class="rounded-full bg-danger/15 px-3 py-1 text-xs font-semibold text-danger">Bloqueado</span>
        </div>

        <p v-if="customer.isBlocked" class="mb-6 rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm">
            Bloqueado para novos agendamentos. Motivo: {{ customer.blockReason }}
        </p>

        <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
            <div class="space-y-6">
                <section class="card" aria-labelledby="agendamentos">
                    <h2 id="agendamentos" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Agendamentos</h2>
                    <ul v-if="bookings.length" class="divide-y divide-line">
                        <li v-for="b in bookings" :key="b.id">
                            <Link :href="`/painel/agenda/${b.id}`" class="flex flex-wrap items-center gap-3 py-3 hover:text-accent">
                                <span class="flex-1">
                                    <span class="block font-medium capitalize">{{ b.dateLabel }}, {{ b.start }}</span>
                                    <span class="text-sm text-ink-muted">{{ b.service.name }}</span>
                                </span>
                                <StatusBadge :tone="b.tone" :label="b.statusLabel" />
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-ink-muted">Nenhum agendamento.</p>
                </section>

                <section class="card" aria-labelledby="extrato">
                    <h2 id="extrato" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Extrato de créditos</h2>
                    <div v-if="entries.length" class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="text-xs uppercase tracking-wider text-ink-muted">
                                <tr>
                                    <th scope="col" class="py-2 pr-4 font-semibold">Data</th>
                                    <th scope="col" class="py-2 pr-4 font-semibold">Lançamento</th>
                                    <th scope="col" class="py-2 text-right font-semibold">Minutos</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                <tr v-for="e in entries" :key="e.id">
                                    <td class="py-2 pr-4 whitespace-nowrap text-ink-muted tabular-nums">{{ e.at }}</td>
                                    <td class="py-2 pr-4">
                                        {{ e.type }}
                                        <span v-if="e.note" class="block text-xs text-ink-muted">{{ e.note }}</span>
                                        <span v-if="e.expiresAt" class="block text-xs text-ink-muted">Vence em {{ e.expiresAt }}</span>
                                    </td>
                                    <td class="py-2 text-right tabular-nums" :class="e.minutes < 0 ? 'text-danger' : 'text-success'">
                                        {{ e.minutes > 0 ? '+' : '' }}{{ duration(e.minutes) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="text-sm text-ink-muted">Sem movimentação.</p>
                </section>
            </div>

            <aside class="space-y-3 max-lg:order-first">
                <div class="card">
                    <p class="text-sm text-ink-muted">Saldo disponível</p>
                    <p class="text-3xl font-semibold tabular-nums">{{ credits(balanceMinutes) }}</p>
                    <p class="text-sm text-ink-muted">{{ duration(balanceMinutes) }}</p>
                    <button type="button" class="btn-ghost mt-3 w-full" @click="(adjust.reset(), adjust.clearErrors(), (adjusting = true))">Ajustar saldo</button>
                </div>

                <div class="card space-y-1 text-sm">
                    <p v-if="customer.phone"><span class="text-ink-muted">WhatsApp:</span> {{ customer.phone }}</p>
                    <p v-if="customer.email"><span class="text-ink-muted">E-mail:</span> {{ customer.email }}</p>
                    <p v-if="customer.notes" class="whitespace-pre-line pt-2">{{ customer.notes }}</p>
                    <button type="button" class="btn-ghost mt-3 w-full" @click="editing = true">Editar dados</button>
                    <button
                        type="button"
                        class="mt-2 w-full"
                        :class="customer.isBlocked ? 'btn-ghost' : 'btn-danger'"
                        @click="customer.isBlocked ? toggleBlock() : (block.reset(), (blocking = true))"
                    >
                        {{ customer.isBlocked ? 'Desbloquear' : 'Bloquear' }}
                    </button>
                </div>

                <div v-if="!customer.isAnonymized" class="card space-y-2 text-sm">
                    <p class="card-title">Privacidade (LGPD)</p>
                    <p v-if="customer.whatsappOptOutAt" class="text-ink-muted">Recusou avisos por WhatsApp em {{ customer.whatsappOptOutAt }}.</p>
                    <p v-else-if="customer.whatsappConsentAt" class="text-ink-muted">
                        Aceitou avisos por WhatsApp em {{ customer.whatsappConsentAt }}{{ consentSources[customer.whatsappConsentSource] ? ', ' + consentSources[customer.whatsappConsentSource] : '' }}.
                    </p>
                    <p v-else class="text-ink-muted">Sem aceite registrado para avisos por WhatsApp.</p>
                    <a :href="`${base}/dados`" class="btn-ghost mt-2 w-full">Exportar dados (JSON)</a>
                    <button type="button" class="btn-danger w-full" @click="(erase.reset(), (erasing = true))">Excluir dados da cliente</button>
                </div>
            </aside>
        </div>

        <Modal :open="editing" title="Editar cliente" @close="editing = false">
            <form class="space-y-4" @submit.prevent="saveEdit">
                <Field id="e-nome" label="Nome" :error="edit.errors.name" v-slot="{ describedby, invalid }">
                    <input id="e-nome" v-model="edit.name" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>
                <Field id="e-tel" label="WhatsApp" :error="edit.errors.phone" v-slot="{ describedby, invalid }">
                    <input id="e-tel" v-model="edit.phone" type="tel" class="input" :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>
                <Field id="e-email" label="E-mail" :error="edit.errors.email" v-slot="{ describedby, invalid }">
                    <input id="e-email" v-model="edit.email" type="email" class="input" :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>
                <Field id="e-obs" label="Observações" :error="edit.errors.notes" v-slot="{ describedby }">
                    <textarea id="e-obs" v-model="edit.notes" rows="3" class="input" :aria-describedby="describedby" />
                </Field>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="editing = false">Cancelar</button>
                    <button type="submit" class="btn-primary" :disabled="edit.processing">Salvar</button>
                </div>
            </form>
        </Modal>

        <Modal :open="adjusting" title="Ajustar saldo" @close="adjusting = false">
            <form class="space-y-4" @submit.prevent="saveAdjust">
                <fieldset class="flex gap-4 text-sm">
                    <legend class="sr-only">Tipo de ajuste</legend>
                    <label class="flex items-center gap-2"><input v-model="adjust.direction" type="radio" value="add" class="accent-[var(--mbp-accent)]" /> Adicionar</label>
                    <label class="flex items-center gap-2"><input v-model="adjust.direction" type="radio" value="remove" class="accent-[var(--mbp-accent)]" /> Remover</label>
                </fieldset>

                <div class="grid grid-cols-2 gap-3">
                    <Field id="aj-horas" label="Horas (créditos)">
                        <input id="aj-horas" v-model="adjust.hours" type="number" min="0" max="1000" class="input" />
                    </Field>
                    <Field id="aj-min" label="Minutos">
                        <select id="aj-min" v-model="adjust.extra_minutes" class="input">
                            <option :value="0">0</option>
                            <option :value="15">15</option>
                            <option :value="30">30</option>
                            <option :value="45">45</option>
                        </select>
                    </Field>
                </div>
                <p class="text-sm text-ink-muted">Total: <strong class="tabular-nums">{{ duration(adjustMinutes) }}</strong></p>
                <p v-if="adjust.errors.minutes" class="text-sm text-danger">{{ adjust.errors.minutes }}</p>

                <Field v-if="adjust.direction === 'add'" id="aj-validade" label="Validade em dias (opcional)" hint="Em branco: o crédito não vence." :error="adjust.errors.expires_in_days" v-slot="{ describedby, invalid }">
                    <input id="aj-validade" v-model="adjust.expires_in_days" type="number" min="1" class="input" :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>

                <Field id="aj-motivo" label="Motivo" :error="adjust.errors.reason" v-slot="{ describedby, invalid }">
                    <input id="aj-motivo" v-model="adjust.reason" class="input" required minlength="3" :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>

                <p v-if="adjust.errors.booking" class="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger" role="alert">{{ adjust.errors.booking }}</p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="adjusting = false">Cancelar</button>
                    <button type="submit" class="btn-primary" :disabled="adjust.processing || adjustMinutes === 0">Salvar ajuste</button>
                </div>
            </form>
        </Modal>

        <Modal :open="erasing" title="Excluir dados da cliente" @close="erasing = false">
            <form class="space-y-4" @submit.prevent="doErase">
                <p class="text-sm">
                    Sem agendamentos nem pedidos, a ficha é apagada de vez. Com histórico, o nome, o contato e as observações são removidos e os
                    agendamentos e pagamentos ficam guardados sem dados pessoais, pelo prazo legal. Não dá para desfazer.
                </p>
                <label class="flex items-start gap-2 text-sm">
                    <input v-model="erase.confirm" type="checkbox" class="mt-1 accent-[var(--mbp-accent)]" />
                    Entendo que os dados de {{ customer.name }} não poderão ser recuperados.
                </label>
                <p v-if="erase.errors.confirm" class="text-sm text-danger">Marque a confirmação para continuar.</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="erasing = false">Cancelar</button>
                    <button type="submit" class="btn-danger" :disabled="erase.processing || !erase.confirm">Excluir dados</button>
                </div>
            </form>
        </Modal>

        <Modal :open="blocking" title="Bloquear cliente" @close="blocking = false">
            <form class="space-y-4" @submit.prevent="toggleBlock">
                <p class="text-sm">O cliente não consegue mais agendar. Os agendamentos atuais continuam.</p>
                <Field id="bl-motivo" label="Motivo" :error="block.errors.reason" v-slot="{ describedby, invalid }">
                    <input id="bl-motivo" v-model="block.reason" class="input" required minlength="3" :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="blocking = false">Cancelar</button>
                    <button type="submit" class="btn-danger" :disabled="block.processing">Bloquear</button>
                </div>
            </form>
        </Modal>
    </PainelLayout>
</template>
