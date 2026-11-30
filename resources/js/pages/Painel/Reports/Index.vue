<script setup>
import { computed, reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import BarChart from '../../../components/charts/BarChart.vue';
import Donut from '../../../components/charts/Donut.vue';
import Ring from '../../../components/charts/Ring.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import Icon from '../../../components/painel/Icon.vue';
import { money } from '../../../composables/format';

const props = defineProps({
    period: { type: Object, required: true },
    presets: { type: Array, required: true },
    report: { type: Object, required: true },
});

const custom = reactive({ de: props.period.from, ate: props.period.to });

function pick(days) {
    router.get('/painel/relatorios', { dias: days }, { preserveScroll: true });
}

function applyCustom() {
    router.get('/painel/relatorios', { de: custom.de, ate: custom.ate }, { preserveScroll: true });
}

// Mesmo período no CSV de faturamento.
const revenueCsv = computed(() =>
    props.period.preset ? `/painel/relatorios/faturamento.csv?dias=${props.period.preset}` : `/painel/relatorios/faturamento.csv?de=${props.period.from}&ate=${props.period.to}`,
);

function moneyShort(cents) {
    const reais = cents / 100;
    if (reais >= 1000) return `R$ ${(reais / 1000).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} mil`;
    return `R$ ${Math.round(reais)}`;
}

const k = computed(() => props.report.kpis);
const kpis = computed(() => [
    { label: 'Faturamento', value: money(k.value.revenue), hint: `${money(k.value.bookingRevenue)} em atendimentos · ${money(k.value.salesRevenue)} em vendas`, icon: 'pagamentos' },
    { label: 'Atendimentos concluídos', value: k.value.completed, hint: `${k.value.bookings} agendamento(s) no período`, icon: 'agenda' },
    { label: 'Ticket médio', value: money(k.value.avgTicket), hint: 'por atendimento concluído', icon: 'servicos' },
    { label: 'Novas clientes', value: k.value.newCustomers, hint: `${k.value.noShows} falta(s) · ${k.value.cancelled} cancelado(s)`, icon: 'clientes' },
]);

const SLICES = ['var(--mbp-accent)', '#3f6ad8', '#d653c1', '#2bc155', '#ffa755', '#20c997'];
const statusColors = { success: '#2bc155', danger: '#f72b50', warning: '#ffa755', neutral: '#9aa0ac' };
const statusTotal = computed(() => props.report.byStatus.reduce((s, r) => s + r.count, 0));
</script>

<template>
    <Head title="Relatórios" />

    <PainelLayout title="Relatórios">
        <template #actions>
            <a href="/painel/relatorios/clientes.csv" class="btn-ghost"><Icon name="download" :size="16" />Clientes (CSV)</a>
            <a :href="revenueCsv" class="btn-primary"><Icon name="download" :size="16" />Faturamento (CSV)</a>
        </template>

        <!-- Período -->
        <section class="card mb-6 flex flex-wrap items-end justify-between gap-4" aria-label="Período">
            <div>
                <p class="card-title">Período</p>
                <p class="text-xs text-ink-muted">{{ period.label }}</p>
            </div>
            <div class="flex flex-wrap items-end gap-3">
                <div class="flex rounded-lg bg-surface p-1 text-xs font-medium" role="group" aria-label="Períodos prontos">
                    <button
                        v-for="d in presets"
                        :key="d"
                        type="button"
                        class="rounded-md px-3 py-1.5 transition"
                        :class="period.preset === d ? 'bg-accent text-accent-ink' : 'text-ink-muted hover:text-ink'"
                        :aria-pressed="period.preset === d"
                        @click="pick(d)"
                    >
                        {{ d }} dias
                    </button>
                </div>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="applyCustom">
                    <label class="text-xs text-ink-muted">De<input v-model="custom.de" type="date" class="input mt-1 py-1.5!" required /></label>
                    <label class="text-xs text-ink-muted">Até<input v-model="custom.ate" type="date" class="input mt-1 py-1.5!" required /></label>
                    <button type="submit" class="btn-ghost py-2!" :class="period.preset === null ? 'border-accent text-accent' : ''">Aplicar</button>
                </form>
            </div>
        </section>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
            <!-- Indicadores -->
            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 xl:col-span-12 xl:grid-cols-4">
                <div v-for="item in kpis" :key="item.label" class="card flex items-start gap-4">
                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-accent/10 text-accent"><Icon :name="item.icon" :size="22" /></span>
                    <div class="min-w-0">
                        <p class="text-xs text-ink-muted">{{ item.label }}</p>
                        <p class="text-2xl font-semibold tabular-nums">{{ item.value }}</p>
                        <p class="mt-0.5 text-[11px] text-ink-muted">{{ item.hint }}</p>
                    </div>
                </div>
            </div>

            <!-- Faturamento no tempo -->
            <section class="card xl:col-span-8" aria-labelledby="r-fat">
                <div class="mb-4 flex items-center justify-between">
                    <h2 id="r-fat" class="card-title">Faturamento no período</h2>
                    <span class="text-xs text-ink-muted">{{ report.revenueSeries.labels.length > 62 ? 'por semana' : 'por dia' }}</span>
                </div>
                <BarChart :labels="report.revenueSeries.labels" :values="report.revenueSeries.values" :format="moneyShort" :height="280" />
            </section>

            <!-- Ocupação -->
            <section class="card flex flex-col items-center justify-center text-center xl:col-span-4" aria-labelledby="r-ocup">
                <h2 id="r-ocup" class="card-title mb-4 self-start">Ocupação da agenda</h2>
                <Ring :percent="k.occupancy" :size="150" />
                <p class="mt-4 max-w-xs text-xs text-ink-muted">Horas reservadas sobre as horas de atendimento disponíveis (horários de trabalho menos bloqueios).</p>
            </section>

            <!-- Por status -->
            <section class="card xl:col-span-5" aria-labelledby="r-status">
                <h2 id="r-status" class="card-title mb-4">Agendamentos por status</h2>
                <div v-if="report.byStatus.length" class="grid items-center gap-6 sm:grid-cols-[auto_1fr]">
                    <div class="relative mx-auto">
                        <Donut :segments="report.byStatus.map((r) => ({ label: r.label, value: r.count, color: statusColors[r.tone] ?? '#9aa0ac' }))" :size="160" :thickness="28" />
                        <p class="absolute inset-0 grid place-items-center text-center text-xs text-ink-muted">
                            <span><strong class="block text-xl text-ink">{{ statusTotal }}</strong>no total</span>
                        </p>
                    </div>
                    <ul class="space-y-2">
                        <li v-for="r in report.byStatus" :key="r.label" class="flex items-center justify-between gap-3 text-sm">
                            <StatusBadge :tone="r.tone" :label="r.label" />
                            <span class="font-semibold tabular-nums">{{ r.count }}</span>
                        </li>
                    </ul>
                </div>
                <p v-else class="text-sm text-ink-muted">Nenhum agendamento no período.</p>
            </section>

            <!-- Por serviço -->
            <section class="card xl:col-span-7" aria-labelledby="r-serv">
                <h2 id="r-serv" class="card-title mb-4">Por serviço</h2>
                <div v-if="report.byService.length" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-[11px] uppercase tracking-wider text-ink-muted">
                                <th class="pb-3 font-semibold">Serviço</th>
                                <th class="pb-3 text-right font-semibold">Agendamentos</th>
                                <th class="pb-3 text-right font-semibold">Recebido</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr v-for="(s, i) in report.byService" :key="s.name">
                                <td class="py-3"><span class="mr-2 inline-block size-2.5 rounded-full" :style="{ background: SLICES[i % SLICES.length] }" />{{ s.name }}</td>
                                <td class="py-3 text-right tabular-nums">{{ s.count }}</td>
                                <td class="py-3 text-right font-semibold tabular-nums">{{ money(s.revenue) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="text-sm text-ink-muted">Nenhum atendimento no período.</p>

                <template v-if="report.salesByType.length">
                    <h3 class="card-title mb-3 mt-6 text-sm!">Vendas</h3>
                    <ul class="divide-y divide-line text-sm">
                        <li v-for="s in report.salesByType" :key="s.label" class="flex justify-between py-2.5">
                            <span>{{ s.label }} <span class="text-ink-muted">· {{ s.count }}</span></span>
                            <span class="font-semibold tabular-nums">{{ money(s.revenue) }}</span>
                        </li>
                    </ul>
                </template>
            </section>

            <!-- Clientes mais frequentes -->
            <section class="card xl:col-span-12" aria-labelledby="r-cli">
                <div class="mb-4 flex items-center justify-between">
                    <h2 id="r-cli" class="card-title">Clientes mais frequentes</h2>
                    <a href="/painel/relatorios/clientes.csv" class="text-xs font-semibold text-accent">Exportar todas (CSV)</a>
                </div>
                <div v-if="report.topCustomers.length" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-[11px] uppercase tracking-wider text-ink-muted">
                                <th class="pb-3 font-semibold">Cliente</th>
                                <th class="pb-3 text-right font-semibold">Atendimentos</th>
                                <th class="pb-3 text-right font-semibold">Pago</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr v-for="(c, i) in report.topCustomers" :key="c.id">
                                <td class="py-3">
                                    <Link :href="`/painel/clientes/${c.id}`" class="flex items-center gap-3 hover:text-accent">
                                        <span class="grid size-9 place-items-center rounded-lg text-xs font-bold text-white" :style="{ background: SLICES[i % SLICES.length] }">{{ c.name.slice(0, 1).toUpperCase() }}</span>
                                        {{ c.name }}
                                    </Link>
                                </td>
                                <td class="py-3 text-right tabular-nums">{{ c.visits }}</td>
                                <td class="py-3 text-right font-semibold tabular-nums">{{ money(c.spent) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="text-sm text-ink-muted">Nenhum atendimento concluído no período.</p>
            </section>
        </div>
    </PainelLayout>
</template>
