<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
});

const emit = defineEmits(['close']);
const dialog = ref(null);

// <dialog> nativo: foco preso, Esc fecha e o fundo fica inerte.
watch(
    () => props.open,
    (open) => {
        if (!dialog.value) return;
        if (open && !dialog.value.open) dialog.value.showModal();
        if (!open && dialog.value.open) dialog.value.close();
    },
    { flush: 'post' },
);

onBeforeUnmount(() => dialog.value?.open && dialog.value.close());
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-[min(32rem,calc(100vw-2rem))] rounded-2xl border border-line bg-surface-raised p-0 text-ink backdrop:bg-black/50"
        :aria-label="title"
        @close="emit('close')"
        @click.self="emit('close')"
    >
        <div class="max-h-[85vh] overflow-y-auto p-6">
            <div class="mb-4 flex items-start justify-between gap-4">
                <h2 class="font-display text-2xl font-semibold">{{ title }}</h2>
                <button type="button" class="rounded-full px-2 text-xl leading-none text-ink-muted hover:text-ink" aria-label="Fechar" @click="emit('close')">×</button>
            </div>
            <slot />
        </div>
    </dialog>
</template>
