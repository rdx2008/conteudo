<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Modal from '../../../components/Modal.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { money, duration } from '../../../composables/format';

const props = defineProps({
    week: { type: Object, required: true },
    days: { type: Array, required: true },
    awaiting: { type: Array, required: true },
    filters: { type: Object, required: true },
    statusOptions: { type: Object, required: true },
    services: { type: Array, required: true },
    customers: { type: Array, required: true },
    calendarUrl: { type: String, default: null },
});

// Agenda no celular: link secreto (.ics) para o Google Agenda ou iPhone.
const phoneOpen = ref(false);
const copied = ref(false);
const webcalUrl = computed(() => (props.calendarUrl ? props.calendarUrl.replace(/^https?:/, 'webcal:') : null));
const googleUrl = computed(() => (webcalUrl.value ? `https://calendar.google.com/calendar/r?cid=${encodeURIComponent(webcalUrl.value)}` : null));

function calendar(disable = false) {
    router.post('/painel/agenda/calendario', disable ? { disable: 1 } : {}, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => (phoneOpen.value = !disable),
    });
}

async function copyCalendar() {
    try {
        await navigator.clipboard.writeText(props.calendarUrl);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        copied.value = false;
    }
}

const status = ref(props.filters.status ?? '');

function go(params) {
    router.get('/painel/agenda', { semana: props.week.start, status: status.value || undefined, ...params }, { preserveState: true, preserveScroll: true });
}

watch(status, () => go({}));

const total = computed(() => props.days.reduce((n, d) => n + d.bookings.length, 0));

const toneBorder = {
    warning: 'border-l-accent',
    success: 'border-l-success',
    danger: 'border-l-danger',
    neutral: 'border-l-line',
};

function approve(booking) {
    router.post(`/painel/agenda/${booking.id}/approve`, {}, { preserveScroll: true });
}

// ---- Novo agendamento ----
const creating = ref(false);
const newCustomer = ref(false);
const slots = ref([]);
const loadingSlots = ref(false);

const form = useForm({
    customer_id: '',
    new_customer: { name: '', phone: '', email: '' },
    service_id: props.services[0]?.id ?? '',
    date: props.week.today,
    time: '',
    outside_hours: false,
    use_credit: false,
    notes: '',
});

const selectedService = computed(() => props.services.find((s) => s.id === Number(form.service_id)));

async function loadSlots() {
    form.time = '';
    slots.value = [];

    if (!form.service_id || !form.date || form.outside_hours) return;

    loadingSlots.value = true;
    try {
        const query = new URLSearchParams({ service_id: form.service_id, date: form.date });
        const response = await fetch(`/painel/agenda/horarios-livres?${query}`, { headers: { Accept: 'application/json' } });
        slots.value = response.ok ? (await response.json()).slots : [];
    } finally {
        loadingSlots.value = false;
    }
}

watch(() => [form.service_id, form.date, form.outside_hours, creating.value], () => creating.value && loadSlots());

function openCreate(date = null) {
    form.reset();
    form.clearErrors();
    if (date) form.date = date;
    newCustomer.value = props.customers.length === 0;
    creating.value = true;
}

function submit() {
    form
        .transform((data) => ({
            ...data,
            customer_id: newCustomer.value ? null : data.customer_id || null,
            new_customer: newCustomer.value ? data.new_customer : null,
        }))
        .post('/painel/agenda', { onSuccess: () => (creating.value = false) });
}
</script>

<template>
    <Head title="Agenda" />

    <PainelLayout title="Agenda">
        <template #actions>
            <button type="button" class="btn-ghost" @click="phoneOpen = true">Agenda no celular</button>
            <button type="button" class="btn-primary" @click="openCreate()">+ Novo agendamento</button>
        </template>

        <!-- Aguardando ação -->
        <section v-if="awaiting.length" class="card mb-6" aria-labelledby="pendencias">
            <h2 id="pendencias" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">
                Aguardando você ({{ awaiting.length }})
            </h2>
            <ul class="divide-y divide-line">
                <li v-for="b in awaiting" :key="b.id" class="flex flex-wrap items-center gap-3 py-3">
                    <Link :href="`/painel/agenda/${b.id}`" class="min-w-0 flex-1">
                        <p class="font-medium">{{ b.customer.name }} · {{ b.service.name }}</p>
                        <p class="text-sm text-ink-muted">{{ b.dateLabel }}, {{ b.start }}–{{ b.end }}</p>
                    </Link>
                    <StatusBadge :tone="b.tone" :label="b.statusLabel" />
                    <button v-if="b.status === 'pending'" type="button" class="btn-primary py-1.5" @click="approve(b)">Aprovar</button>
                </li>
            </ul>
        </section>

        <!-- Navegação da semana -->
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <button type="button" class="btn-ghost px-3" aria-label="Semana anterior" @click="go({ semana: week.prev })">←</button>
            <button type="button" class="btn-ghost" @click="go({ semana: week.today })">Hoje</button>
            <button type="button" class="btn-ghost px-3" aria-label="Próxima semana" @click="go({ semana: week.next })">→</button>
            <p class="ml-2 font-medium capitalize">{{ week.label }}</p>

            <label for="filtro-status" class="sr-only">Filtrar por status</label>
            <select id="filtro-status" v-model="status" class="input ml-auto w-auto">
                <option value="">Todos os status</option>
                <option v-for="(label, value) in statusOptions" :key="value" :value="value">{{ label }}</option>
            </select>
        </div>

        <!-- Semana: 7 colunas em tela larga, 4 ou 2 em telas menores, lista no celular -->
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-7">
            <section
                v-for="day in days"
                :key="day.date"
                class="min-w-0 rounded-2xl border bg-surface-raised p-3"
                :class="[day.isToday ? 'border-accent' : 'border-line', day.bookings.length ? '' : 'max-sm:hidden']"
                :aria-label="`${day.label} ${day.dayMonth}`"
            >
                <header class="mb-2 flex items-baseline justify-between">
                    <p class="text-sm font-semibold capitalize" :class="day.isToday ? 'text-accent' : ''">
                        {{ day.label }} <span class="tabular-nums text-ink-muted">{{ day.dayMonth }}</span>
                    </p>
                    <button type="button" class="text-lg leading-none text-ink-muted hover:text-accent" :aria-label="`Agendar em ${day.dayMonth}`" @click="openCreate(day.date)">+</button>
                </header>

                <ul class="space-y-2">
                    <li v-for="b in day.bookings" :key="b.id">
                        <!-- Status pela cor da borda; o texto vai no title e para leitores de tela. -->
                        <Link
                            :href="`/painel/agenda/${b.id}`"
                            class="block rounded-lg border border-l-4 border-line px-2.5 py-2 text-sm hover:border-accent"
                            :class="[toneBorder[b.tone], b.isActive ? '' : 'opacity-60']"
                            :title="b.statusLabel"
                        >
                            <p class="whitespace-nowrap font-semibold tabular-nums">{{ b.start }}–{{ b.end }}</p>
                            <p class="truncate">{{ b.customer.name }}</p>
                            <p class="truncate text-xs text-ink-muted">{{ b.service.name }}</p>
                            <p class="truncate text-xs" :class="b.tone === 'danger' ? 'text-danger' : b.tone === 'success' ? 'text-success' : 'text-ink-muted'">
                                {{ b.statusLabel }}<span v-if="b.clientConfirmed"> · presença ✓</span>
                            </p>
                        </Link>
                    </li>
                </ul>
            </section>
        </div>

        <p v-if="total === 0" class="mt-6 text-center text-ink-muted">Nenhum agendamento nesta semana.</p>

        <!-- Novo agendamento -->
        <Modal :open="phoneOpen" title="Agenda no celular" @close="phoneOpen = false">
            <div class="space-y-4 text-sm">
                <p>Seus atendimentos aparecem sozinhos no calendário do celular, junto com os seus compromissos. Atualiza a cada poucos minutos.</p>

                <template v-if="calendarUrl">
                    <div class="grid gap-2 sm:grid-cols-2">
                        <a :href="googleUrl" target="_blank" rel="noopener" class="btn-primary text-center">Adicionar no Google Agenda</a>
                        <a :href="webcalUrl" class="btn-ghost text-center">Adicionar no iPhone</a>
                    </div>
                    <div class="flex gap-2">
                        <input :value="calendarUrl" readonly class="input min-w-0 flex-1 text-xs" aria-label="Link da agenda" @focus="$event.target.select()" />
                        <button type="button" class="btn-ghost shrink-0" @click="copyCalendar">{{ copied ? 'Copiado' : 'Copiar' }}</button>
                    </div>
                    <p class="text-xs text-ink-muted">
                        Este link é só seu: quem tiver ele vê os nomes e horários das clientes. Se mandou para alguém por engano, gere um novo.
                    </p>
                    <div class="flex flex-wrap justify-end gap-2">
                        <button type="button" class="btn-ghost" @click="calendar(true)">Desativar</button>
                        <button type="button" class="btn-ghost" @click="calendar()">Gerar link novo</button>
                    </div>
                </template>
                <div v-else class="flex justify-end">
                    <button type="button" class="btn-primary" @click="calendar()">Ativar agenda no celular</button>
                </div>
            </div>
        </Modal>

        <Modal :open="creating" title="Novo agendamento" @close="creating = false">
            <form class="space-y-4" @submit.prevent="submit">
                <fieldset class="space-y-3">
                    <legend class="mb-2 flex w-full items-center justify-between text-sm font-medium">
                        Cliente
                        <button v-if="customers.length" type="button" class="text-xs text-accent underline underline-offset-4" @click="newCustomer = !newCustomer">
                            {{ newCustomer ? 'Escolher existente' : '+ Novo cliente' }}
                        </button>
                    </legend>

                    <template v-if="!newCustomer">
                        <label for="ag-cliente" class="sr-only">Cliente</label>
                        <select id="ag-cliente" v-model="form.customer_id" class="input" required :aria-invalid="!!form.errors.customer_id">
                            <option value="" disabled>Selecione…</option>
                            <option v-for="c in customers" :key="c.id" :value="c.id" :disabled="c.is_blocked">
                                {{ c.name }}{{ c.phone ? ` · ${c.phone}` : '' }}{{ c.is_blocked ? ' (bloqueado)' : '' }}
                            </option>
                        </select>
                        <p v-if="form.errors.customer_id" class="text-sm text-danger">{{ form.errors.customer_id }}</p>
                    </template>

                    <template v-else>
                        <Field id="ag-nome" label="Nome" :error="form.errors['new_customer.name']" v-slot="{ describedby, invalid }">
                            <input id="ag-nome" v-model="form.new_customer.name" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                        </Field>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <Field id="ag-tel" label="WhatsApp" :error="form.errors['new_customer.phone']" v-slot="{ describedby, invalid }">
                                <input id="ag-tel" v-model="form.new_customer.phone" type="tel" class="input" :aria-invalid="invalid" :aria-describedby="describedby" />
                            </Field>
                            <Field id="ag-email" label="E-mail" :error="form.errors['new_customer.email']" v-slot="{ describedby, invalid }">
                                <input id="ag-email" v-model="form.new_customer.email" type="email" class="input" :aria-invalid="invalid" :aria-describedby="describedby" />
                            </Field>
                        </div>
                    </template>
                </fieldset>

                <Field id="ag-servico" label="Serviço" :error="form.errors.service_id" v-slot="{ describedby, invalid }">
                    <select id="ag-servico" v-model="form.service_id" class="input" required :aria-invalid="invalid" :aria-describedby="describedby">
                        <option v-for="s in services" :key="s.id" :value="s.id">{{ s.name }} · {{ duration(s.duration_minutes) }} · {{ money(s.price_cents) }}</option>
                    </select>
                </Field>
                <p v-if="!services.length" class="text-sm text-danger">
                    Cadastre um serviço antes. <Link href="/painel/servicos" class="underline">Ir para serviços</Link>
                </p>

                <Field id="ag-data" label="Data" :error="form.errors.date" v-slot="{ describedby, invalid }">
                    <input id="ag-data" v-model="form.date" type="date" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>

                <div>
                    <div class="mb-1 flex items-center justify-between">
                        <p id="ag-horario-label" class="text-sm font-medium">Horário</p>
                        <label class="flex items-center gap-2 text-xs">
                            <input v-model="form.outside_hours" type="checkbox" class="accent-[var(--mbp-accent)]" />
                            Fora do expediente
                        </label>
                    </div>

                    <input v-if="form.outside_hours" v-model="form.time" type="time" class="input" required aria-labelledby="ag-horario-label" />
                    <template v-else>
                        <p v-if="loadingSlots" class="text-sm text-ink-muted">Carregando horários…</p>
                        <p v-else-if="!slots.length" class="text-sm text-ink-muted">Sem horários livres nesse dia.</p>
                        <div v-else class="grid grid-cols-4 gap-2 sm:grid-cols-5" role="radiogroup" aria-labelledby="ag-horario-label">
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
                    </template>
                    <p v-if="form.errors.time" class="text-sm text-danger">{{ form.errors.time }}</p>
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.use_credit" type="checkbox" class="accent-[var(--mbp-accent)]" />
                    Usar créditos do cliente
                    <span v-if="selectedService" class="text-ink-muted">({{ duration(selectedService.duration_minutes) }})</span>
                </label>

                <Field id="ag-obs" label="Observações" :error="form.errors.notes" v-slot="{ describedby }">
                    <textarea id="ag-obs" v-model="form.notes" rows="2" class="input" :aria-describedby="describedby" />
                </Field>

                <p v-if="form.errors.booking" class="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger" role="alert">{{ form.errors.booking }}</p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="creating = false">Cancelar</button>
                    <button type="submit" class="btn-primary" :disabled="form.processing || !form.time">Agendar</button>
                </div>
            </form>
        </Modal>
    </PainelLayout>
</template>
