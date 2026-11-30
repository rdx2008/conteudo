<script setup>
import { computed } from 'vue';
import { chartId, smoothPath } from './path';

const props = defineProps({
    values: { type: Array, required: true },
    color: { type: String, default: 'var(--mbp-accent)' },
    width: { type: Number, default: 96 },
    height: { type: Number, default: 44 },
});

const id = chartId('spark');

const points = computed(() => {
    const max = Math.max(1, ...props.values);
    const step = props.values.length > 1 ? props.width / (props.values.length - 1) : 0;
    return props.values.map((v, i) => [Math.round(i * step * 10) / 10, Math.round((props.height - 4 - (v / max) * (props.height - 8)) * 10) / 10]);
});

const line = computed(() => smoothPath(points.value));
const area = computed(() => (points.value.length ? `${line.value} L${props.width},${props.height} L0,${props.height} Z` : ''));
</script>

<template>
    <svg :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" aria-hidden="true" class="shrink-0 overflow-visible">
        <defs>
            <linearGradient :id="id" x1="0" x2="0" y1="0" y2="1">
                <stop offset="0%" :stop-color="color" stop-opacity="0.25" />
                <stop offset="100%" :stop-color="color" stop-opacity="0" />
            </linearGradient>
        </defs>
        <path :d="area" :fill="`url(#${id})`" />
        <path :d="line" fill="none" :stroke="color" stroke-width="2.5" stroke-linecap="round" />
    </svg>
</template>
