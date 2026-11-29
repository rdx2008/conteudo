<script setup>
defineProps({
    tone: { type: String, default: 'neutral' },
    label: { type: String, required: true },
});

const tones = {
    warning: 'bg-accent/15 text-ink',
    success: 'bg-success/15 text-success',
    danger: 'bg-danger/15 text-danger',
    neutral: 'bg-line text-ink-muted',
};
</script>

<template>
    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap" :class="tones[tone] ?? tones.neutral">
        {{ label }}
    </span>
</template>
