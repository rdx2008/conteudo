<script setup>
import { computed } from 'vue';

// Anel de progresso com o percentual no meio.
const props = defineProps({
    percent: { type: Number, required: true },
    size: { type: Number, default: 84 },
    color: { type: String, default: 'var(--mbp-accent)' },
});

const r = computed(() => (props.size - 12) / 2);
const c = computed(() => 2 * Math.PI * r.value);
const dash = computed(() => `${(Math.min(100, Math.max(0, props.percent)) / 100) * c.value} ${c.value}`);
</script>

<template>
    <svg :width="size" :height="size" :viewBox="`0 0 ${size} ${size}`" role="img" :aria-label="`${percent}%`">
        <circle :cx="size / 2" :cy="size / 2" :r="r" fill="none" stroke="var(--mbp-line)" stroke-width="10" />
        <circle
            :cx="size / 2"
            :cy="size / 2"
            :r="r"
            fill="none"
            :stroke="color"
            stroke-width="10"
            stroke-linecap="round"
            :stroke-dasharray="dash"
            :transform="`rotate(-90 ${size / 2} ${size / 2})`"
        />
        <text :x="size / 2" :y="size / 2 + 5" text-anchor="middle" font-size="15" font-weight="600" fill="var(--mbp-ink)">{{ percent }}%</text>
    </svg>
</template>
