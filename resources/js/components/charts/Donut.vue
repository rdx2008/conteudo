<script setup>
import { computed } from 'vue';

// Rosca com várias fatias: segments [{ label, value, color }].
const props = defineProps({
    segments: { type: Array, required: true },
    size: { type: Number, default: 180 },
    thickness: { type: Number, default: 34 },
});

const r = computed(() => (props.size - props.thickness) / 2);
const c = computed(() => 2 * Math.PI * r.value);
const total = computed(() => props.segments.reduce((sum, s) => sum + s.value, 0));

const arcs = computed(() => {
    let offset = 0;
    return props.segments.map((s) => {
        const len = total.value ? (s.value / total.value) * c.value : 0;
        const arc = { ...s, dash: `${len} ${c.value - len}`, offset: -offset };
        offset += len;
        return arc;
    });
});
</script>

<template>
    <svg
        :width="size"
        :height="size"
        :viewBox="`0 0 ${size} ${size}`"
        role="img"
        :aria-label="segments.map((s) => `${s.label}: ${s.value}`).join(', ')"
    >
        <circle :cx="size / 2" :cy="size / 2" :r="r" fill="none" stroke="var(--mbp-line)" :stroke-width="thickness" />
        <g :transform="`rotate(-90 ${size / 2} ${size / 2})`">
            <circle
                v-for="a in arcs"
                :key="a.label"
                :cx="size / 2"
                :cy="size / 2"
                :r="r"
                fill="none"
                :stroke="a.color"
                :stroke-width="thickness"
                :stroke-dasharray="a.dash"
                :stroke-dashoffset="a.offset"
            />
        </g>
    </svg>
</template>
