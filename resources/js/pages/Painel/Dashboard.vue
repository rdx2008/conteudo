<script setup>
import { Head, Link } from '@inertiajs/vue3';
import PainelLayout from '../../layouts/PainelLayout.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { money } from '../../composables/format';

defineProps({
    hasAgenda: { type: Boolean, required: true },
    stats: { type: Object, required: true },
    today: { type: Array, required: true },
    upcoming: { type: Array, required: true },
});
</script>

<template>
    <Head title="Visão geral" />

    <PainelLayout title="Visão geral">
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Link href="/painel/agenda" class="card hover:border-accent">
                <p class="text-sm text-ink-muted">Atendimentos hoje</p>
                <p class="mt-1 text-3xl font-semibold tabular-nums">{{ stats.today }}</p>
            </Link>
            <Link href="/painel/agenda" class="card hover:border-accent" :class="stats.awaiting ? 'border-accent' : ''">
                <p class="text-sm text-ink-muted">Aguardando você</p>
                <p class="mt-1 text-3xl font-semibold tabular-nums">{{ stats.awaiting }}</p>
            </Link>
            <div class="card">
                <p class="text-sm text-ink-muted">Recebido no mês</p>
                <p class="mt-1 text-3xl font-semibold tabular-nums">{{ money(stats.monthRevenueCents) }}</p>
            </div>
            <div class="card">
                <p class="text-sm text-ink-muted">Concluídos no mês</p>
                <p class="mt-1 text-3xl font-semibold tabular-nums">{{ stats.monthCompleted }}</p>
            </div>
        </div>

        <div v-if="hasAgenda" class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="card" aria-labelledby="hoje">
                <h2 id="hoje" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Hoje</h2>
                <ul v-if="today.length" class="divide-y divide-line">
                    <li v-for="b in today" :key="b.id">
                        <Link :href="`/painel/agenda/${b.id}`" class="flex items-center gap-3 py-3 hover:text-accent">
                            <span class="w-24 font-semibold tabular-nums">{{ b.start }}–{{ b.end }}</span>
                            <span class="min-w-0 flex-1 truncate">{{ b.customer.name }} · <span class="text-ink-muted">{{ b.service.name }}</span></span>
                            <StatusBadge :tone="b.tone" :label="b.statusLabel" />
                        </Link>
                    </li>
                </ul>
                <p v-else class="text-sm text-ink-muted">Nenhum atendimento hoje.</p>
            </section>

            <section class="card" aria-labelledby="proximos">
                <h2 id="proximos" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Próximos</h2>
                <ul v-if="upcoming.length" class="divide-y divide-line">
                    <li v-for="b in upcoming" :key="b.id">
                        <Link :href="`/painel/agenda/${b.id}`" class="flex items-center gap-3 py-3 hover:text-accent">
                            <span class="w-28 capitalize">{{ b.dateLabel }}<br /><span class="tabular-nums text-ink-muted">{{ b.start }}</span></span>
                            <span class="min-w-0 flex-1 truncate">{{ b.customer.name }} · <span class="text-ink-muted">{{ b.service.name }}</span></span>
                            <StatusBadge :tone="b.tone" :label="b.statusLabel" />
                        </Link>
                    </li>
                </ul>
                <p v-else class="text-sm text-ink-muted">Nada agendado nos próximos dias.</p>
            </section>
        </div>

        <p class="mt-6 text-sm text-ink-muted">
            Plano {{ stats.plan ?? '—' }} · {{ stats.services }} serviço(s) ativo(s)
            <template v-if="!stats.services"> · <Link href="/painel/servicos" class="underline underline-offset-4">cadastre seu primeiro serviço</Link></template>
        </p>
    </PainelLayout>
</template>
