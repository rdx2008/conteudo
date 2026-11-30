<script setup>
import { computed, ref } from 'vue';
import { niceMax } from './path';

const props = defineProps({
    labels: { type: Array, required: true },
    values: { type: Array, required: true },
    height: { type: Number, default: 240 },
    color: { type: String, default: 'var(--mbp-accent)' },
    format: { type: Function, default: (v) => String(v) },
});

const W = 640;
const pad = { top: 22, right: 8, bottom: 28, left: 60 };
const hover = ref(null);

const max = computed(() => niceMax(Math.max(0, ...props.values)));
const ticks = computed(() => [0, 1, 2, 3, 4].map((i) => (max.value / 4) * i));
const plotW = W - pad.left - pad.right;
const plotH = computed(() => props.height - pad.top - pad.bottom);
const slot = computed(() => plotW / Math.max(1, props.values.length));
const barW = computed(() => Math.min(18, slot.value * 0.45));
// Rótulos do eixo X sem encavalar: no máximo ~12.
const labelEvery = computed(() => Math.max(1, Math.ceil(props.labels.length / 12)));

function y(v) {
    return pad.top + plotH.value - (v / max.value) * plotH.value;
}
</script>

<template>
    <svg :viewBox="`0 0 ${W} ${height}`" class="block w-full" role="img" aria-label="Gráfico de barras">
        <g v-for="t in ticks" :key="t">
            <line :x1="pad.left" :x2="W - pad.right" :y1="y(t)" :y2="y(t)" stroke="var(--mbp-line)" stroke-dasharray="3 4" />
            <text :x="pad.left - 8" :y="y(t) + 4" text-anchor="end" font-size="11" fill="var(--mbp-ink-muted)">{{ format(t) }}</text>
        </g>
        <g v-for="(v, i) in values" :key="i" @mouseenter="hover = i" @mouseleave="hover = null">
            <rect :x="pad.left + slot * i" :y="pad.top" :width="slot" :height="plotH" fill="transparent" />
            <rect
                :x="pad.left + slot * i + (slot - barW) / 2"
                :y="y(v)"
                :width="barW"
                :height="Math.max(0, pad.top + plotH - y(v))"
                rx="4"
                :fill="color"
                :opacity="hover === null || hover === i ? 1 : 0.45"
            />
            <text v-if="i % labelEvery === 0" :x="pad.left + slot * i + slot / 2" :y="height - 8" text-anchor="middle" font-size="11" fill="var(--mbp-ink-muted)">{{ labels[i] }}</text>
            <text
                v-if="hover === i"
                :x="pad.left + slot * i + slot / 2"
                :y="Math.max(14, y(v) - 8)"
                text-anchor="middle"
                font-size="12"
                font-weight="600"
                fill="var(--mbp-ink)"
            >
                {{ format(v) }}
            </text>
        </g>
    </svg>
</template>
