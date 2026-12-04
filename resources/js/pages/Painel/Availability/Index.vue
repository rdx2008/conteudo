<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({
    week: { type: Array, required: true },
    blocks: { type: Array, required: true },
    settings: { type: Object, required: true },
    timezone: { type: String, required: true },
});

// ---- Grade semanal ----
const hours = useForm({ week: JSON.parse(JSON.stringify(props.week)) });

function addInterval(day) {
    const last = day.intervals.at(-1);
    day.intervals.push(last ? { start: last.end, end: last.end < '18:00' ? '18:00' : '22:00' } : { start: '09:00', end: '18:00' });
}

function copyToWeekdays(source) {
    hours.week.forEach((day) => {
        if (day.weekday >= 1 && day.weekday <= 5 && day !== source) {
            day.intervals = source.intervals.map((i) => ({ ...i }));
        }
    });
}

function saveHours() {
    hours.put('/painel/horarios/semana', { preserveScroll: true, onSuccess: () => hours.defaults() });
}

// ---- Bloqueios ----
const block = useForm({ date: '', full_day: true, start: '', end: '', reason: '' });

function addBlock() {
    block.post('/painel/horarios/bloqueios', { preserveScroll: true, onSuccess: () => block.reset() });
}

function removeBlock(item) {
    router.delete(`/painel/horarios/bloqueios/${item.id}`, { preserveScroll: true });
}

// ---- Política ----
const policy = useForm({ ...props.settings });

function savePolicy() {
    policy.put('/painel/horarios/configuracoes', { preserveScroll: true, onSuccess: () => policy.defaults() });
}

const intervalError = (d, j, key) => hours.errors[`week.${d}.intervals.${j}.${key}`];
</script>

<template>
    <Head title="Horários" />

    <PainelLayout title="Horários">
        <p class="-mt-4 mb-6 text-sm text-ink-muted">Fuso horário: {{ timezone }}</p>

        <div class="grid gap-6 xl:grid-cols-2">
            <!-- Grade semanal -->
            <section class="card" aria-labelledby="grade">
                <h2 id="grade" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Horário de atendimento</h2>
                <p class="mb-4 text-sm text-ink-muted">Para o almoço, use duas faixas no mesmo dia.</p>

                <form @submit.prevent="saveHours">
                    <ul class="divide-y divide-line">
                        <li v-for="(day, d) in hours.week" :key="day.weekday" class="py-3">
                            <div class="flex flex-wrap items-start gap-3">
                                <p class="w-20 pt-2 text-sm font-medium">{{ day.label }}</p>

                                <div class="flex-1 space-y-2">
                                    <p v-if="!day.intervals.length" class="pt-2 text-sm text-ink-muted">Fechado</p>

                                    <div v-for="(interval, j) in day.intervals" :key="j" class="flex flex-wrap items-center gap-2">
                                        <label :for="`h-${day.weekday}-${j}-ini`" class="sr-only">{{ day.label }}, início da faixa {{ j + 1 }}</label>
                                        <input :id="`h-${day.weekday}-${j}-ini`" v-model="interval.start" type="time" class="input w-28" :aria-invalid="!!intervalError(d, j, 'start')" />
                                        <span aria-hidden="true">–</span>
                                        <label :for="`h-${day.weekday}-${j}-fim`" class="sr-only">{{ day.label }}, fim da faixa {{ j + 1 }}</label>
                                        <input :id="`h-${day.weekday}-${j}-fim`" v-model="interval.end" type="time" class="input w-28" :aria-invalid="!!intervalError(d, j, 'end')" />
                                        <button type="button" class="px-2 text-lg text-ink-muted hover:text-danger" :aria-label="`Remover faixa ${j + 1} de ${day.label}`" @click="day.intervals.splice(j, 1)">×</button>
                                        <p v-if="intervalError(d, j, 'start') || intervalError(d, j, 'end')" class="w-full text-sm text-danger">
                                            {{ intervalError(d, j, 'start') || intervalError(d, j, 'end') }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex flex-col items-end gap-1 pt-1">
                                    <button type="button" class="text-xs text-accent underline underline-offset-4" @click="addInterval(day)">+ Faixa</button>
                                    <button v-if="day.weekday === 1 && day.intervals.length" type="button" class="text-xs text-ink-muted underline underline-offset-4" @click="copyToWeekdays(day)">
                                        Copiar até sexta
                                    </button>
                                </div>
                            </div>
                        </li>
                    </ul>

                    <div class="mt-4 flex justify-end">
                        <button type="submit" class="btn-primary" :disabled="hours.processing || !hours.isDirty">Salvar horários</button>
                    </div>
                </form>
            </section>

            <div class="space-y-6">
                <!-- Bloqueios -->
                <section class="card" aria-labelledby="bloqueios">
                    <h2 id="bloqueios" class="mb-4 text-sm font-semibold uppercase tracking-widest text-accent">Bloqueios</h2>

                    <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="addBlock">
                        <Field id="b-data" label="Data" :error="block.errors.date" v-slot="{ describedby, invalid }">
                            <input id="b-data" v-model="block.date" type="date" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                        </Field>
                        <Field id="b-motivo" label="Motivo (opcional)" :error="block.errors.reason" v-slot="{ describedby }">
                            <input id="b-motivo" v-model="block.reason" class="input" maxlength="255" :aria-describedby="describedby" />
                        </Field>

                        <label class="flex items-center gap-2 text-sm sm:col-span-2">
                            <input v-model="block.full_day" type="checkbox" class="accent-[var(--mbp-accent)]" />
                            Dia inteiro
                        </label>

                        <template v-if="!block.full_day">
                            <Field id="b-ini" label="Das" :error="block.errors.start" v-slot="{ describedby, invalid }">
                                <input id="b-ini" v-model="block.start" type="time" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                            </Field>
                            <Field id="b-fim" label="Até" :error="block.errors.end" v-slot="{ describedby, invalid }">
                                <input id="b-fim" v-model="block.end" type="time" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                            </Field>
                        </template>

                        <div class="flex justify-end sm:col-span-2">
                            <button type="submit" class="btn-primary" :disabled="block.processing">Adicionar bloqueio</button>
                        </div>
                    </form>

                    <ul v-if="blocks.length" class="mt-4 divide-y divide-line border-t border-line">
                        <li v-for="b in blocks" :key="b.id" class="flex items-center gap-3 py-2 text-sm">
                            <span class="flex-1">
                                <span class="font-medium capitalize">{{ b.weekday }} {{ b.date }}</span>
                                · {{ b.start ? `${b.start}–${b.end}` : 'dia inteiro' }}
                                <span v-if="b.reason" class="text-ink-muted"> · {{ b.reason }}</span>
                            </span>
                            <button type="button" class="text-ink-muted hover:text-danger" :aria-label="`Remover bloqueio de ${b.date}`" @click="removeBlock(b)">Remover</button>
                        </li>
                    </ul>
                    <p v-else class="mt-4 text-sm text-ink-muted">Nenhum bloqueio futuro.</p>
                </section>

                <!-- Política -->
                <section class="card" aria-labelledby="politica">
                    <h2 id="politica" class="mb-4 text-sm font-semibold uppercase tracking-widest text-accent">Regras de agendamento</h2>

                    <form class="space-y-5" @submit.prevent="savePolicy">
                        <fieldset class="grid gap-3 sm:grid-cols-2">
                            <legend class="mb-2 text-sm font-medium">Agenda</legend>
                            <Field id="p-intervalo" label="Intervalo entre horários" :error="policy.errors.slot_interval_minutes">
                                <select id="p-intervalo" v-model.number="policy.slot_interval_minutes" class="input">
                                    <option v-for="m in [15, 20, 30, 45, 60]" :key="m" :value="m">{{ m }} min</option>
                                </select>
                            </Field>
                            <Field id="p-buffer" label="Pausa entre atendimentos (min)" :error="policy.errors.buffer_minutes">
                                <input id="p-buffer" v-model.number="policy.buffer_minutes" type="number" min="0" max="120" class="input" />
                            </Field>
                            <Field id="p-antecedencia" label="Antecedência mínima (horas)" :error="policy.errors.min_notice_hours">
                                <input id="p-antecedencia" v-model.number="policy.min_notice_hours" type="number" min="0" class="input" />
                            </Field>
                            <Field id="p-limite" label="Agenda aberta por (dias)" :error="policy.errors.max_advance_days">
                                <input id="p-limite" v-model.number="policy.max_advance_days" type="number" min="1" max="365" class="input" />
                            </Field>
                        </fieldset>

                        <fieldset class="space-y-3">
                            <legend class="mb-2 text-sm font-medium">Aprovação e pagamento</legend>
                            <label class="flex items-center gap-2 text-sm">
                                <input v-model="policy.auto_confirm" type="checkbox" class="accent-[var(--mbp-accent)]" />
                                Confirmar automaticamente os agendamentos do site
                            </label>
                            <label class="flex items-center gap-2 text-sm">
                                <input v-model="policy.prepay_required" type="checkbox" class="accent-[var(--mbp-accent)]" />
                                Exigir pagamento antecipado (salvo cobertura por crédito)
                            </label>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <Field id="p-prazo" label="Prazo para pagar (min)" :error="policy.errors.payment_window_minutes">
                                    <input id="p-prazo" v-model.number="policy.payment_window_minutes" type="number" min="5" class="input" :disabled="!policy.prepay_required" />
                                </Field>
                                <Field id="p-liberar" label="Liberar pendentes após (horas)" hint="0 = nunca" :error="policy.errors.pending_auto_release_hours">
                                    <input id="p-liberar" v-model.number="policy.pending_auto_release_hours" type="number" min="0" max="168" class="input" />
                                </Field>
                            </div>
                        </fieldset>

                        <fieldset class="space-y-3">
                            <legend class="mb-2 text-sm font-medium">Sinal (opcional para a cliente)</legend>
                            <label class="flex items-center gap-2 text-sm">
                                <input v-model="policy.deposit_enabled" type="checkbox" class="accent-[var(--mbp-accent)]" :disabled="policy.prepay_required" />
                                Oferecer pagar um sinal ao agendar
                            </label>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <Field id="p-sinal" label="Valor do sinal (% do serviço)" :error="policy.errors.deposit_percent">
                                    <input id="p-sinal" v-model.number="policy.deposit_percent" type="number" min="10" max="90" class="input" :disabled="!policy.deposit_enabled || policy.prepay_required" />
                                </Field>
                            </div>
                            <p class="text-xs text-ink-muted">
                                A cliente escolhe: pagar o sinal, pagar tudo ou pagar no dia. Ninguém é obrigado.
                                Precisa do pagamento online conectado. Com o pagamento antecipado obrigatório ligado, o sinal não aparece.
                            </p>
                        </fieldset>

                        <fieldset class="space-y-3">
                            <legend class="mb-2 text-sm font-medium">Cartão fidelidade</legend>
                            <label class="flex items-center gap-2 text-sm">
                                <input v-model="policy.loyalty_enabled" type="checkbox" class="accent-[var(--mbp-accent)]" />
                                Dar um presente a cada tantos atendimentos
                            </label>
                            <div class="grid gap-3 sm:grid-cols-3">
                                <Field id="p-fid-visitas" label="Atendimentos para completar" :error="policy.errors.loyalty_visits">
                                    <input id="p-fid-visitas" v-model.number="policy.loyalty_visits" type="number" min="2" max="50" class="input" :disabled="!policy.loyalty_enabled" />
                                </Field>
                                <Field id="p-fid-premio" label="Presente (min de crédito)" :error="policy.errors.loyalty_reward_minutes">
                                    <input id="p-fid-premio" v-model.number="policy.loyalty_reward_minutes" type="number" min="15" max="600" step="15" class="input" :disabled="!policy.loyalty_enabled" />
                                </Field>
                                <Field id="p-fid-validade" label="Validade do presente (dias)" hint="0 = não vence" :error="policy.errors.loyalty_reward_validity_days">
                                    <input id="p-fid-validade" v-model.number="policy.loyalty_reward_validity_days" type="number" min="0" max="730" class="input" :disabled="!policy.loyalty_enabled" />
                                </Field>
                            </div>
                            <p class="text-xs text-ink-muted">Conta cada atendimento marcado como concluído na agenda. A cliente acompanha o cartão em Minha conta.</p>
                        </fieldset>

                        <fieldset class="space-y-3">
                            <legend class="mb-2 text-sm font-medium">Cancelamento e remarcação</legend>
                            <label class="flex items-center gap-2 text-sm">
                                <input v-model="policy.allow_reschedule" type="checkbox" class="accent-[var(--mbp-accent)]" />
                                Cliente pode remarcar pelo link
                            </label>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <Field id="p-remarca" label="Remarcações por agendamento" :error="policy.errors.reschedule_limit">
                                    <input id="p-remarca" v-model.number="policy.reschedule_limit" type="number" min="0" max="10" class="input" :disabled="!policy.allow_reschedule" />
                                </Field>
                                <Field id="p-cancela" label="Cancelar sem custo até (horas antes)" :error="policy.errors.cancel_min_hours">
                                    <input id="p-cancela" v-model.number="policy.cancel_min_hours" type="number" min="0" class="input" />
                                </Field>
                                <Field id="p-retencao" label="Retenção no cancelamento tardio e na falta (%)" :error="policy.errors.retention_percent">
                                    <input id="p-retencao" v-model.number="policy.retention_percent" type="number" min="0" max="100" class="input" />
                                </Field>
                                <Field id="p-validade" label="Validade do crédito devolvido (dias)" hint="0 = não vence" :error="policy.errors.refund_credit_validity_days">
                                    <input id="p-validade" v-model.number="policy.refund_credit_validity_days" type="number" min="0" class="input" />
                                </Field>
                            </div>
                            <p class="text-xs text-ink-muted">A devolução é sempre em crédito, nunca em dinheiro.</p>
                        </fieldset>

                        <div class="flex justify-end">
                            <button type="submit" class="btn-primary" :disabled="policy.processing || !policy.isDirty">Salvar regras</button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </PainelLayout>
</template>
