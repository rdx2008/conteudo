<script setup>
import { Head, router } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';

defineProps({ entries: { type: Array, required: true } });

function remove(e) {
    if (window.confirm(`Tirar ${e.customer} da lista de espera?`)) router.delete(`/painel/lista-de-espera/${e.id}`, { preserveScroll: true });
}
</script>

<template>
    <Head title="Lista de espera" />

    <PainelLayout title="Lista de espera">
        <section class="card" aria-labelledby="espera">
            <h2 id="espera" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Quem pediu aviso</h2>
            <p class="mb-4 text-sm text-ink-muted">Quando um cliente não acha horário no seu site, ele entra aqui. Se alguém desmarcar, as primeiras da fila daquele dia recebem o link para reservar, automaticamente.</p>

            <p v-if="!entries.length" class="text-sm text-ink-muted">Ninguém na fila agora.</p>
            <ul v-else class="divide-y divide-line">
                <li v-for="e in entries" :key="e.id" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 text-sm">
                    <span class="w-28 font-medium tabular-nums">{{ e.weekday }}, {{ e.day }}</span>
                    <span class="min-w-0 flex-1"><strong>{{ e.customer }}</strong> <span class="text-ink-muted">· {{ e.service }}<template v-if="e.phone"> · {{ e.phone }}</template></span></span>
                    <span class="rounded-full px-2 py-0.5 text-xs" :class="e.notified ? 'bg-success/10 text-success' : 'bg-surface text-ink-muted'">{{ e.notified ? `Avisada ${e.notifiedAt}` : 'Aguardando' }}</span>
                    <button type="button" class="btn-ghost py-1 text-xs" :aria-label="`Remover ${e.customer}`" @click="remove(e)">Remover</button>
                </li>
            </ul>
        </section>
    </PainelLayout>
</template>
