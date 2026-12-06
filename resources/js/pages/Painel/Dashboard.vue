<script setup>
import { computed, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import PainelLayout from '../../layouts/PainelLayout.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import Sparkline from '../../components/charts/Sparkline.vue';
import LineChart from '../../components/charts/LineChart.vue';
import BarChart from '../../components/charts/BarChart.vue';
import Donut from '../../components/charts/Donut.vue';
import Ring from '../../components/charts/Ring.vue';
import Icon from '../../components/painel/Icon.vue';
import { money } from '../../composables/format';

const props = defineProps({
    hasAgenda: { type: Boolean, required: true },
    stats: { type: Object, required: true },
    metrics: { type: Object, default: null },
    today: { type: Array, required: true },
    upcoming: { type: Array, required: true },
    onboarding: { type: Object, required: true },
    safetyUrl: { type: String, default: null },
});

const page = usePage();
const tenant = computed(() => page.props.tenant);
const user = computed(() => page.props.auth?.user);

const GREEN = '#2bc155';
const BLUE = '#3f6ad8';
const RED = '#f72b50';
const PINK = '#d653c1';
const SLICES = ['var(--mbp-accent)', BLUE, PINK, GREEN];

/** 125000 → "R$ 1,3 mil" (eixos dos gráficos). */
function moneyShort(cents) {
    const reais = cents / 100;
    if (reais >= 1000) return `R$ ${(reais / 1000).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} mil`;
    return `R$ ${Math.round(reais)}`;
}

const kpis = computed(() => {
    const m = props.metrics;
    return [
        { label: 'Atendimentos hoje', value: props.stats.today, spark: m?.spark.bookings, color: RED, href: '/painel/agenda' },
        { label: 'Aguardando você', value: props.stats.awaiting, spark: m?.spark.requests, color: GREEN, href: '/painel/agenda' },
        { label: 'Recebido no mês', value: money(props.stats.monthRevenueCents), spark: m?.spark.revenue, color: BLUE, trend: m?.trend.revenue },
        { label: 'Concluídos no mês', value: props.stats.monthCompleted, spark: m?.spark.completed, color: PINK, trend: m?.trend.completed },
    ];
});

/* Gráfico de atendimentos: diário, semanal ou mensal. */
const period = ref('monthly');
const periods = [
    { key: 'daily', label: 'Diário' },
    { key: 'weekly', label: 'Semanal' },
    { key: 'monthly', label: 'Mensal' },
];
const activity = computed(() => {
    const data = props.metrics?.activity[period.value];
    if (!data) return null;
    return {
        labels: data.labels,
        series: [
            { name: 'Concluídos', color: GREEN, values: data.completed },
            { name: 'Agendados', color: BLUE, values: data.requests },
            { name: 'Cancelados', color: RED, values: data.cancelled },
        ],
    };
});

const services = computed(() => props.metrics?.topServices ?? []);
const servicesTotal = computed(() => services.value.reduce((sum, s) => sum + s.count, 0));

const rates = computed(() => {
    const r = props.metrics?.rates;
    if (!r) return [];
    return [
        { label: 'Aceitos', hint: 'pedidos que viraram horário', value: r.confirmation, color: 'var(--mbp-accent)' },
        { label: 'Presença', hint: 'concluídos × faltas', value: r.attendance, color: GREEN },
        { label: 'Cancelamento', hint: 'cancelados no período', value: r.cancellation, color: RED },
        { label: 'Pagos', hint: 'atendimentos já pagos', value: r.paid, color: BLUE },
    ];
});

const toneDot = { success: GREEN, danger: RED, warning: '#ffa755', neutral: '#b3b3b3' };

const presence = computed(() => props.metrics?.presence);
</script>

<template>
    <Head title="Visão geral" />

    <PainelLayout title="Visão geral">
        <!-- ── Contato de confiança: atendimento em andamento ── -->
        <div v-if="safetyUrl" class="mb-6 flex flex-wrap items-center gap-3 rounded-xl border border-accent/50 bg-accent/10 p-4" role="status">
            <span class="text-sm"><strong>Atendimento em andamento.</strong> Seu contato de confiança está acompanhando.</span>
            <a :href="safetyUrl" class="btn-primary ml-auto">Terminei ou preciso de ajuda</a>
        </div>
        <!-- ── Primeiros passos: some quando o perfil está completo ── -->
        <section v-if="onboarding.next.length" class="card mb-6" aria-labelledby="passos">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 id="passos" class="text-sm font-semibold uppercase tracking-widest text-accent">Primeiros passos</h2>
                    <p class="mt-1 text-sm text-ink-muted">{{ onboarding.done }} de {{ onboarding.total }} concluídos. Perfil completo recebe mais agendamentos e contatos.</p>
                </div>
                <div class="flex items-center gap-3" role="img" :aria-label="`Perfil ${onboarding.score}% completo`">
                    <div class="h-2 w-40 overflow-hidden rounded-full bg-surface"><div class="h-full rounded-full bg-accent" :style="{ width: onboarding.score + '%' }" /></div>
                    <span class="text-lg font-semibold tabular-nums">{{ onboarding.score }}%</span>
                </div>
            </div>
            <ul class="mt-4 grid gap-3 md:grid-cols-3">
                <li v-for="s in onboarding.next" :key="s.key">
                    <Link :href="s.href" class="block h-full rounded-xl border border-line p-4 transition hover:border-accent">
                        <p class="text-sm font-medium">{{ s.label }}</p>
                        <p class="mt-1 text-xs text-ink-muted">{{ s.hint }}</p>
                        <span class="mt-2 inline-block text-xs text-accent">Fazer agora →</span>
                    </Link>
                </li>
            </ul>
        </section>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
            <!-- ── Indicadores com mini gráficos ─────────────── -->
            <section class="card grid grid-cols-1 gap-0 p-0! sm:grid-cols-2 xl:col-span-6" aria-label="Indicadores">
                <component
                    :is="k.href ? Link : 'div'"
                    v-for="(k, i) in kpis"
                    :key="k.label"
                    :href="k.href"
                    class="flex items-center justify-between gap-3 p-6"
                    :class="[i % 2 === 0 ? 'sm:border-r sm:border-line' : '', i < 2 ? 'border-b border-line' : i === 2 ? 'border-b border-line sm:border-b-0' : '']"
                >
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-center gap-2">
                            <span class="text-2xl font-semibold tabular-nums">{{ k.value }}</span>
                            <span
                                v-if="k.trend !== undefined && k.trend !== null"
                                class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold"
                                :class="k.trend >= 0 ? 'bg-success/15 text-success' : 'bg-danger/15 text-danger'"
                            >
                                {{ k.trend >= 0 ? '+' : '' }}{{ k.trend }}%
                            </span>
                        </p>
                        <p class="mt-0.5 text-xs text-ink-muted">{{ k.label }}</p>
                    </div>
                    <Sparkline v-if="k.spark" :values="k.spark" :color="k.color" />
                </component>
            </section>

            <!-- ── Cartão da profissional ───────────────────── -->
            <section class="card xl:col-span-6 xl:row-span-1" aria-label="Seu perfil">
                <div class="flex flex-wrap items-start gap-4">
                    <span class="grid size-14 shrink-0 place-items-center rounded-xl bg-accent/15 text-2xl font-bold text-accent sm:size-20">
                        {{ (tenant?.name ?? '?').slice(0, 1).toUpperCase() }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xl font-semibold">{{ tenant?.name }}</p>
                        <p class="text-sm text-accent">{{ stats.plan ? `Plano ${stats.plan}` : tenant?.statusLabel }}</p>
                        <p class="mt-1 text-xs text-ink-muted">{{ user?.email }} · {{ stats.services }} serviço(s) ativo(s)</p>
                    </div>
                    <Link href="/painel/site" class="btn-primary w-full sm:w-auto">Editar meu site</Link>
                </div>

                <div v-if="services.length" class="mt-6 grid items-center gap-6 sm:grid-cols-[1fr_auto]">
                    <div>
                        <p class="card-title mb-4">Serviços mais pedidos</p>
                        <div v-for="(s, i) in services" :key="s.name" class="mb-4 last:mb-0">
                            <div class="mb-1.5 h-1.5 w-full overflow-hidden rounded-full bg-line">
                                <div class="h-full rounded-full" :style="{ width: `${s.percent}%`, background: SLICES[i] }" />
                            </div>
                            <p class="flex justify-between text-xs">
                                <span class="truncate text-ink-muted">{{ s.name }}</span>
                                <span class="font-semibold">{{ s.percent }}%</span>
                            </p>
                        </div>
                    </div>
                    <div class="relative mx-auto">
                        <Donut :segments="services.map((s, i) => ({ label: s.name, value: s.count, color: SLICES[i] }))" :size="170" :thickness="32" />
                        <p class="absolute inset-0 grid place-items-center text-center text-xs text-ink-muted">
                            <span><strong class="block text-xl text-ink">{{ servicesTotal }}</strong>em 90 dias</span>
                        </p>
                    </div>
                </div>
                <p v-else-if="hasAgenda" class="mt-6 text-sm text-ink-muted">
                    Os serviços mais pedidos aparecem aqui depois dos primeiros agendamentos.
                    <Link v-if="!stats.services" href="/painel/servicos" class="font-semibold text-accent">Cadastre seu primeiro serviço</Link>
                </p>
            </section>

            <template v-if="metrics">
                <!-- ── Atendimentos ─────────────────────────── -->
                <section class="card xl:col-span-6" aria-labelledby="graf-atend">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h2 id="graf-atend" class="card-title">Atendimentos</h2>
                        <div class="flex rounded-lg bg-surface p-1 text-xs font-medium" role="tablist">
                            <button
                                v-for="p in periods"
                                :key="p.key"
                                type="button"
                                role="tab"
                                :aria-selected="period === p.key"
                                class="rounded-md px-3 py-1.5 transition"
                                :class="period === p.key ? 'bg-accent text-accent-ink' : 'text-ink-muted hover:text-ink'"
                                @click="period = p.key"
                            >
                                {{ p.label }}
                            </button>
                        </div>
                    </div>
                    <div class="mb-2 flex flex-wrap gap-4 text-xs">
                        <span v-for="s in activity.series" :key="s.name" class="flex items-center gap-1.5 font-medium">
                            <span class="size-2.5 rounded-full" :style="{ background: s.color }" />{{ s.name }}
                        </span>
                    </div>
                    <LineChart :labels="activity.labels" :series="activity.series" :height="300" />
                </section>

                <!-- ── Hoje ─────────────────────────────────── -->
                <section class="card flex flex-col xl:col-span-6" aria-labelledby="hoje">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 id="hoje" class="card-title">Agenda de hoje</h2>
                        <Link href="/painel/agenda" class="rounded-lg bg-accent/10 px-3 py-1.5 text-xs font-semibold text-accent hover:bg-accent hover:text-accent-ink">Abrir agenda</Link>
                    </div>
                    <ol v-if="today.length" class="pn-scroll -mr-2 max-h-[340px] flex-1 overflow-y-auto pr-2">
                        <li v-for="(b, i) in today" :key="b.id" class="relative flex gap-4 pb-5 last:pb-0">
                            <span v-if="i < today.length - 1" class="absolute left-[5px] top-4 h-full w-px bg-line" aria-hidden="true" />
                            <span class="relative mt-1.5 size-[11px] shrink-0 rounded-full" :style="{ background: toneDot[b.tone] ?? toneDot.neutral }" aria-hidden="true" />
                            <Link :href="`/painel/agenda/${b.id}`" class="flex min-w-0 flex-1 items-start justify-between gap-3 hover:text-accent">
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold tabular-nums">{{ b.start }} – {{ b.end }}</span>
                                    <span class="block truncate text-xs text-ink-muted">{{ b.customer.name }} · {{ b.service.name }}</span>
                                </span>
                                <StatusBadge :tone="b.tone" :label="b.statusLabel" />
                            </Link>
                        </li>
                    </ol>
                    <div v-else class="grid flex-1 place-items-center py-10 text-center text-sm text-ink-muted">
                        <div>
                            <Icon name="calendarCheck" :size="36" class="mx-auto mb-2 text-accent/60" />
                            Nenhum atendimento hoje.
                        </div>
                    </div>
                </section>

                <!-- ── Faturamento ──────────────────────────── -->
                <section class="card xl:col-span-6" aria-labelledby="faturamento">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 id="faturamento" class="card-title">Faturamento</h2>
                        <span class="text-xs text-ink-muted">últimos 12 meses</span>
                    </div>
                    <BarChart :labels="metrics.revenue.labels" :values="metrics.revenue.values" :format="moneyShort" :height="260" />
                </section>

                <!-- ── Atividade recente ────────────────────── -->
                <section class="card xl:col-span-6" aria-labelledby="recentes">
                    <h2 id="recentes" class="card-title mb-4">Pedidos recentes</h2>
                    <ul v-if="metrics.recent.length" class="pn-scroll -mr-2 max-h-[300px] space-y-4 overflow-y-auto pr-2">
                        <li v-for="r in metrics.recent" :key="r.id">
                            <Link :href="`/painel/agenda/${r.id}`" class="flex items-center gap-3 hover:text-accent">
                                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-accent/10 text-accent">
                                    <Icon name="agenda" :size="20" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold">{{ r.customer }} · {{ r.service }}</span>
                                    <span class="block text-xs text-ink-muted">{{ r.when }} · pedido {{ r.ago }}</span>
                                </span>
                                <StatusBadge :tone="r.tone" :label="r.statusLabel" />
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-ink-muted">Os pedidos de horário aparecem aqui.</p>
                </section>

                <!-- ── Clientes frequentes ──────────────────── -->
                <section class="card xl:col-span-6" aria-labelledby="clientes-freq">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 id="clientes-freq" class="card-title">Clientes frequentes</h2>
                        <span class="text-xs text-ink-muted">90 dias</span>
                    </div>
                    <div v-if="metrics.topCustomers.length" class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                        <Link
                            v-for="(c, i) in metrics.topCustomers"
                            :key="c.id"
                            :href="`/painel/clientes/${c.id}`"
                            class="flex items-center gap-3 border-b border-line pb-4 hover:text-accent"
                        >
                            <span class="grid size-11 shrink-0 place-items-center rounded-xl text-sm font-bold text-white" :style="{ background: SLICES[i % 4] }">
                                {{ c.name.slice(0, 1).toUpperCase() }}
                            </span>
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-semibold">{{ c.name }}</span>
                                <span class="block text-xs text-ink-muted">{{ c.visits }} atendimento(s)</span>
                            </span>
                        </Link>
                    </div>
                    <p v-else class="text-sm text-ink-muted">Ainda sem atendimentos concluídos nos últimos 90 dias.</p>
                    <div class="mt-5 text-center">
                        <Link href="/painel/clientes" class="btn-ghost text-accent">Ver todas as clientes</Link>
                    </div>
                </section>

                <!-- ── Indicadores do atendimento ───────────── -->
                <section class="card xl:col-span-6" aria-labelledby="taxas">
                    <div class="mb-5 flex items-center justify-between">
                        <h2 id="taxas" class="card-title">Indicadores</h2>
                        <span class="text-xs text-ink-muted">90 dias</span>
                    </div>
                    <div class="grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-4">
                        <div v-for="r in rates" :key="r.label" class="text-center">
                            <Ring :percent="r.value" :color="r.color" class="mx-auto" />
                            <p class="mt-2 text-[13px] font-semibold leading-tight">{{ r.label }}</p>
                            <p class="text-[11px] text-ink-muted">{{ r.hint }}</p>
                        </div>
                    </div>
                    <div v-if="presence" class="mt-6 grid grid-cols-2 gap-3 border-t border-line pt-5 sm:grid-cols-4">
                        <div>
                            <p class="text-lg font-semibold tabular-nums">{{ presence.linkVisits }}</p>
                            <p class="text-[11px] text-ink-muted">visitas no link da bio</p>
                        </div>
                        <div>
                            <p class="text-lg font-semibold tabular-nums">{{ presence.linkClicks }}</p>
                            <p class="text-[11px] text-ink-muted">cliques nos links curtos</p>
                        </div>
                        <div>
                            <p class="text-lg font-semibold tabular-nums">{{ presence.directoryViews }}</p>
                            <p class="text-[11px] text-ink-muted">visitas no anúncio</p>
                        </div>
                        <div>
                            <p class="text-lg font-semibold tabular-nums">{{ presence.directoryClicks }}</p>
                            <p class="text-[11px] text-ink-muted">cliques em agendar</p>
                        </div>
                    </div>
                </section>

                <!-- ── Próximos atendimentos ────────────────── -->
                <section class="card xl:col-span-12" aria-labelledby="proximos">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 id="proximos" class="card-title">Próximos atendimentos</h2>
                        <Link href="/painel/agenda" class="text-xs font-semibold text-accent">Ver agenda</Link>
                    </div>
                    <div v-if="upcoming.length" class="pn-scroll -mx-1 flex gap-4 overflow-x-auto px-1 pb-2">
                        <Link
                            v-for="b in upcoming"
                            :key="b.id"
                            :href="`/painel/agenda/${b.id}`"
                            class="w-56 shrink-0 rounded-xl border border-line p-5 text-center transition hover:border-accent"
                        >
                            <span class="mx-auto grid size-12 place-items-center rounded-xl bg-accent/10 text-accent">
                                <Icon name="agenda" :size="22" />
                            </span>
                            <p class="mt-3 truncate text-sm font-semibold">{{ b.customer.name }}</p>
                            <p class="truncate text-xs text-accent">{{ b.service.name }}</p>
                            <p class="mt-3 text-xs capitalize text-ink-muted">{{ b.dateLabel }} · {{ b.start }}</p>
                            <StatusBadge :tone="b.tone" :label="b.statusLabel" class="mt-2" />
                        </Link>
                    </div>
                    <p v-else class="text-sm text-ink-muted">Nada agendado nos próximos dias.</p>
                </section>
            </template>

            <section v-else class="card xl:col-span-12">
                <p class="card-title">Agenda bloqueada</p>
                <p class="mt-1 text-sm text-ink-muted">
                    Os gráficos de atendimentos e faturamento aparecem quando a agenda está liberada no seu plano.
                    <Link href="/painel/assinatura" class="font-semibold text-accent">Ver assinatura</Link>
                </p>
            </section>
        </div>
    </PainelLayout>
</template>
