<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Modal from '../../../components/Modal.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { money, duration, credits } from '../../../composables/format';

const props = defineProps({
    booking: { type: Object, required: true },
    cancelPreview: { type: Object, default: null },
    balance: { type: Number, required: true },
});

const can = (action) => props.booking.actions.includes(action);
const url = (action) => `/painel/agenda/${props.booking.id}/${action}`;

function quick(action, confirmText = null) {
    if (confirmText && !window.confirm(confirmText)) return;
    router.post(url(action), {}, { preserveScroll: true });
}

// Ação aberta no modal: reject | cancel | propose | reschedule
const open = ref(null);
const form = useForm({ reason: '', date: props.booking.date, time: '', outside_hours: false });

const titles = {
    reject: 'Recusar agendamento',
    cancel: 'Cancelar agendamento',
    propose: 'Propor outro horário',
    reschedule: 'Remarcar',
};

function openAction(action) {
    form.reset();
    form.clearErrors();
    open.value = action;
}

function submit() {
    form.post(url(open.value), { preserveScroll: true, onSuccess: () => (open.value = null) });
}

// Horários livres para propor ou remarcar (ignorando o próprio agendamento).
const slots = ref([]);
const needsSlots = computed(() => ['propose', 'reschedule'].includes(open.value) && !form.outside_hours);

async function loadSlots() {
    slots.value = [];
    form.time = '';
    if (!needsSlots.value || !form.date) return;

    const query = new URLSearchParams({ service_id: props.booking.service.id, date: form.date, ignore: props.booking.id });
    const response = await fetch(`/painel/agenda/horarios-livres?${query}`, { headers: { Accept: 'application/json' } });
    slots.value = response.ok ? (await response.json()).slots : [];
}

watch(() => [open.value, form.date, form.outside_hours], loadSlots);

async function copyLink() {
    await navigator.clipboard?.writeText(props.booking.manageUrl);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}
const copied = ref(false);
</script>

<template>
    <Head :title="`Agendamento #${booking.id}`" />

    <PainelLayout>
        <Link href="/painel/agenda" class="text-sm text-ink-muted underline underline-offset-4">← Agenda</Link>

        <div class="mt-3 mb-6 flex flex-wrap items-center gap-3">
            <h1 class="font-display text-4xl font-semibold">{{ booking.customer.name }}</h1>
            <StatusBadge :tone="booking.tone" :label="booking.statusLabel" />
            <StatusBadge v-if="booking.clientConfirmed" tone="success" label="Cliente confirmou presença" />
        </div>

        <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
            <div class="space-y-6">
                <section class="card">
                    <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-3 text-sm">
                        <dt class="text-ink-muted">Quando</dt>
                        <dd class="font-medium capitalize">{{ booking.dateLabel }}, {{ booking.start }}–{{ booking.end }}</dd>
                        <dt class="text-ink-muted">Serviço</dt>
                        <dd>{{ booking.service.name }} · {{ duration(booking.durationMinutes) }}</dd>
                        <dt class="text-ink-muted">Valor</dt>
                        <dd class="tabular-nums">
                            {{ money(booking.priceCents) }} · {{ booking.paymentLabel }}
                            <span v-if="booking.creditMinutesUsed && booking.isActive" class="text-ink-muted">({{ credits(booking.creditMinutesUsed) }} reservado{{ booking.creditMinutesUsed > 60 ? 's' : '' }})</span>
                        </dd>
                        <template v-if="booking.paymentDueAt">
                            <dt class="text-ink-muted">Pagar até</dt>
                            <dd>{{ booking.paymentDueAt }}</dd>
                        </template>
                        <template v-if="booking.proposedAt">
                            <dt class="text-ink-muted">Proposto</dt>
                            <dd class="font-medium">{{ booking.proposedAt }} (aguardando o cliente)</dd>
                        </template>
                        <dt class="text-ink-muted">Contato</dt>
                        <dd>
                            <Link :href="`/painel/clientes/${booking.customer.id}`" class="underline underline-offset-4">Ficha do cliente</Link>
                            <span v-if="booking.customer.phone"> · {{ booking.customer.phone }}</span>
                            <span v-if="booking.customer.email"> · {{ booking.customer.email }}</span>
                        </dd>
                        <dt class="text-ink-muted">Origem</dt>
                        <dd>{{ booking.source }}<span v-if="booking.rescheduleCount"> · remarcado {{ booking.rescheduleCount }}x pelo cliente</span></dd>
                        <template v-if="booking.notes">
                            <dt class="text-ink-muted">Observações</dt>
                            <dd class="whitespace-pre-line">{{ booking.notes }}</dd>
                        </template>
                        <template v-if="booking.cancelReason">
                            <dt class="text-ink-muted">Motivo</dt>
                            <dd>{{ booking.cancelReason }}</dd>
                        </template>
                    </dl>
                </section>

                <section class="card" aria-labelledby="historico">
                    <h2 id="historico" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Histórico</h2>
                    <ol class="space-y-3 text-sm">
                        <li v-for="(h, i) in booking.history" :key="i" class="border-l-2 border-line pl-3">
                            <p class="font-medium">{{ h.to }}</p>
                            <p v-if="h.note" class="text-ink-muted">{{ h.note }}</p>
                            <p class="text-xs text-ink-muted">{{ h.at }}<span v-if="h.actor"> · {{ h.actor }}</span></p>
                        </li>
                    </ol>
                </section>
            </div>

            <aside class="space-y-3 max-lg:order-first">
                <div v-if="booking.actions.length" class="card space-y-2">
                    <h2 class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Ações</h2>
                    <button v-if="can('approve')" type="button" class="btn-primary w-full" @click="quick('approve')">Aprovar</button>
                    <button v-if="can('complete')" type="button" class="btn-primary w-full" @click="quick('complete')">Concluir atendimento</button>
                    <button v-if="can('mark-paid')" type="button" class="btn-ghost w-full" @click="quick('mark-paid', 'Registrar o pagamento integral deste agendamento?')">Marcar como pago</button>
                    <button v-if="can('propose')" type="button" class="btn-ghost w-full" @click="openAction('propose')">Propor outro horário</button>
                    <button v-if="can('reschedule')" type="button" class="btn-ghost w-full" @click="openAction('reschedule')">Remarcar</button>
                    <button v-if="can('no-show')" type="button" class="btn-ghost w-full" @click="quick('no-show', 'Registrar que o cliente não compareceu? A retenção da política será aplicada.')">Não compareceu</button>
                    <button v-if="can('reject')" type="button" class="btn-danger w-full" @click="openAction('reject')">Recusar</button>
                    <button v-if="can('cancel')" type="button" class="btn-danger w-full" @click="openAction('cancel')">Cancelar</button>
                </div>

                <div class="card space-y-2 text-sm">
                    <p class="text-ink-muted">Saldo do cliente</p>
                    <p class="text-xl font-semibold tabular-nums">{{ credits(balance) }}</p>
                </div>

                <div class="card space-y-2 text-sm">
                    <p class="text-ink-muted">Link do cliente</p>
                    <p class="text-xs">Por ele o cliente acompanha, cancela e aceita propostas de horário.</p>
                    <button type="button" class="btn-ghost w-full" @click="copyLink">{{ copied ? 'Copiado!' : 'Copiar link' }}</button>
                </div>
            </aside>
        </div>

        <Modal :open="open !== null" :title="titles[open] ?? ''" @close="open = null">
            <form class="space-y-4" @submit.prevent="submit">
                <template v-if="open === 'cancel' && cancelPreview">
                    <p class="text-sm">
                        <template v-if="cancelPreview.covered_minutes > 0">
                            Cancelado pela profissional: {{ duration(cancelPreview.refunded_minutes) }} voltam como crédito para o cliente.
                        </template>
                        <template v-else>Sem pagamento nem crédito a devolver.</template>
                    </p>
                </template>

                <Field v-if="open === 'reject' || open === 'cancel'" id="acao-motivo" label="Motivo (opcional)" :error="form.errors.reason" v-slot="{ describedby, invalid }">
                    <input id="acao-motivo" v-model="form.reason" maxlength="255" class="input" :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>

                <template v-if="open === 'propose' || open === 'reschedule'">
                    <Field id="acao-data" label="Nova data" :error="form.errors.date" v-slot="{ describedby, invalid }">
                        <input id="acao-data" v-model="form.date" type="date" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>

                    <label v-if="open === 'reschedule'" class="flex items-center gap-2 text-sm">
                        <input v-model="form.outside_hours" type="checkbox" class="accent-[var(--mbp-accent)]" />
                        Fora do expediente
                    </label>

                    <div>
                        <p id="acao-hora" class="mb-1 text-sm font-medium">Novo horário</p>
                        <input v-if="!needsSlots" v-model="form.time" type="time" class="input" required aria-labelledby="acao-hora" />
                        <p v-else-if="!slots.length" class="text-sm text-ink-muted">Sem horários livres nesse dia.</p>
                        <div v-else class="grid grid-cols-4 gap-2" role="radiogroup" aria-labelledby="acao-hora">
                            <button
                                v-for="slot in slots"
                                :key="slot"
                                type="button"
                                role="radio"
                                :aria-checked="form.time === slot"
                                class="rounded-lg border py-1.5 text-sm tabular-nums"
                                :class="form.time === slot ? 'border-accent bg-accent text-accent-ink' : 'border-line hover:border-accent'"
                                @click="form.time = slot"
                            >
                                {{ slot }}
                            </button>
                        </div>
                        <p v-if="form.errors.time" class="text-sm text-danger">{{ form.errors.time }}</p>
                    </div>

                    <p v-if="open === 'propose'" class="text-xs text-ink-muted">O horário atual continua reservado até o cliente aceitar pelo link.</p>
                </template>

                <p v-if="form.errors.booking" class="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger" role="alert">{{ form.errors.booking }}</p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="open = null">Voltar</button>
                    <button
                        type="submit"
                        :class="open === 'reject' || open === 'cancel' ? 'btn-danger' : 'btn-primary'"
                        :disabled="form.processing || ((open === 'propose' || open === 'reschedule') && !form.time)"
                    >
                        Confirmar
                    </button>
                </div>
            </form>
        </Modal>
    </PainelLayout>
</template>
