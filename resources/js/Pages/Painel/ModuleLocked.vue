<script setup>
import { Head } from '@inertiajs/vue3';
import PainelLayout from '../../Layouts/PainelLayout.vue';

defineProps({
    module: { type: Object, required: true },
    reason: { type: String, required: true },
    accountUrl: { type: String, required: true },
});
</script>

<template>
    <Head :title="module.label" />

    <PainelLayout>
        <section class="mx-auto max-w-lg rounded-2xl border border-line bg-surface-raised p-8 text-center">
            <p class="text-5xl" aria-hidden="true">{{ module.icon }}</p>
            <h1 class="mt-4 font-display text-3xl font-semibold">{{ module.label }}</h1>
            <p class="mt-2 text-ink-muted">{{ module.description }}</p>

            <template v-if="reason === 'not_contracted'">
                <p class="mt-6">Este módulo não faz parte da sua assinatura.</p>
                <a :href="accountUrl" class="mt-4 inline-block rounded-lg bg-accent px-5 py-2.5 font-semibold text-accent-ink">
                    Contratar módulo
                </a>
            </template>

            <template v-else>
                <p class="mt-6">Sua assinatura precisa estar em dia para usar este módulo.</p>
                <a :href="accountUrl" class="mt-4 inline-block rounded-lg bg-accent px-5 py-2.5 font-semibold text-accent-ink">
                    Regularizar assinatura
                </a>
            </template>
        </section>
    </PainelLayout>
</template>
