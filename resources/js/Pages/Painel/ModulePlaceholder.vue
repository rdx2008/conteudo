<script setup>
import { Head } from '@inertiajs/vue3';
import PainelLayout from '../../Layouts/PainelLayout.vue';

defineProps({
    module: { type: Object, required: true },
});
</script>

<template>
    <Head :title="module.label" />

    <PainelLayout :title="module.label">
        <section class="rounded-2xl border border-dashed border-line p-8">
            <p class="text-ink-muted">{{ module.description }}</p>
            <p class="mt-4 text-sm">Este módulo está liberado na sua assinatura e será implementado na Fase {{ module.phase }}.</p>
        </section>
    </PainelLayout>
</template>
