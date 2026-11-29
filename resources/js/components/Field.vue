<script setup>
// Rótulo + controle + erro, com os atributos de acessibilidade ligados.
defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    error: { type: String, default: '' },
    hint: { type: String, default: '' },
});
</script>

<template>
    <div class="space-y-1">
        <label :for="id" class="text-sm font-medium">{{ label }}</label>
        <slot :describedby="error ? `${id}-erro` : hint ? `${id}-dica` : undefined" :invalid="!!error" />
        <p v-if="hint && !error" :id="`${id}-dica`" class="text-xs text-ink-muted">{{ hint }}</p>
        <p v-if="error" :id="`${id}-erro`" class="text-sm text-danger">{{ error }}</p>
    </div>
</template>
