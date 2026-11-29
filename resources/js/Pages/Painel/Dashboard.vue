<script setup>
import { Head } from '@inertiajs/vue3';
import PainelLayout from '../../Layouts/PainelLayout.vue';

defineProps({
    stats: { type: Object, required: true },
});
</script>

<template>
    <Head title="Visão geral" />

    <PainelLayout title="Visão geral">
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="rounded-2xl border border-line bg-surface-raised p-5">
                <p class="text-sm text-ink-muted">Plano</p>
                <p class="mt-1 text-2xl font-semibold">{{ stats.plan ?? 'Sem plano' }}</p>
            </div>
            <div class="rounded-2xl border border-line bg-surface-raised p-5">
                <p class="text-sm text-ink-muted">Módulos ativos</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">{{ stats.modulesActive }}</p>
            </div>
            <div class="rounded-2xl border border-line bg-surface-raised p-5">
                <p class="text-sm text-ink-muted">Serviços publicados</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">{{ stats.services }}</p>
            </div>
        </div>

        <p class="mt-8 text-sm text-ink-muted">
            Agenda, clientes e agendamentos chegam na próxima fase.
        </p>
    </PainelLayout>
</template>
