<script setup>
import { computed, ref } from 'vue';
import { chartId, niceMax, smoothPath } from './path';

/*
| Gráfico de linhas suaves com grade, eixos e dica ao passar o mouse.
| series: [{ name, color, values }]; a primeira série ganha área preenchida.
*/
const props = defineProps({
    labels: { type: Array, required: true },
    series: { type: Array, required: true },
    height: { type: Number, default: 280 },
    format: { type: Function, default: (v) => String(v) },
});

const W = 640;
const pad = { top: 12, right: 12, bottom: 30, left: 40 };
const id = chartId('line');
const hover = ref(null);

const max = computed(() => niceMax(Math.max(0, ...props.series.flatMap((s) => s.values))));
const ticks = computed(() => [0, 1, 2, 3, 4].map((i) => (max.value / 4) * i));
const plotW = W - pad.left - pad.right;
const plotH = computed(() => props.height - pad.top - pad.bottom);

function x(i) {
    return pad.left + (props.labels.length > 1 ? (plotW * i) / (props.labels.length - 1) : plotW / 2);
}
function y(v) {
    return pad.top + plotH.value - (v / max.value) * plotH.value;
}

const paths = computed(() =>
    props.series.map((s) => {
        const pts = s.values.map((v, i) => [Math.round(x(i) * 10) / 10, Math.round(y(v) * 10) / 10]);
        const line = smoothPath(pts);
        const base = pad.top + plotH.value;
        return { ...s, line, area: pts.length ? `${line} L${pts[pts.length - 1][0]},${base} L${pts[0][0]},${base} Z` : '' };
    }),
);

// Rótulos do eixo X sem encavalar: no máximo ~12.
const labelEvery = computed(() => Math.max(1, Math.ceil(props.labels.length / 12)));

function onMove(event) {
    const rect = event.currentTarget.getBoundingClientRect();
    const px = ((event.clientX - rect.left) / rect.width) * W;
    const i = Math.round(((px - pad.left) / plotW) * (props.labels.length - 1));
    hover.value = Math.min(props.labels.length - 1, Math.max(0, i));
}
</script>

<template>
    <div class="relative">
        <svg
            :viewBox="`0 0 ${W} ${height}`"
            class="block w-full"
            role="img"
            :aria-label="series.map((s) => s.name).join(', ')"
            @mousemove="onMove"
            @mouseleave="hover = null"
        >
            <defs>
                <linearGradient :id="id" x1="0" x2="0" y1="0" y2="1">
                    <stop offset="0%" :stop-color="series[0]?.color" stop-opacity="0.22" />
                    <stop offset="100%" :stop-color="series[0]?.color" stop-opacity="0" />
                </linearGradient>
            </defs>

            <g v-for="t in ticks" :key="t">
                <line :x1="pad.left" :x2="W - pad.right" :y1="y(t)" :y2="y(t)" stroke="var(--mbp-line)" stroke-dasharray="3 4" />
                <text :x="pad.left - 8" :y="y(t) + 4" text-anchor="end" font-size="11" fill="var(--mbp-ink-muted)">{{ format(t) }}</text>
            </g>

            <template v-for="(label, i) in labels" :key="label + i">
                <text v-if="i % labelEvery === 0" :x="x(i)" :y="height - 8" text-anchor="middle" font-size="11" fill="var(--mbp-ink-muted)">{{ label }}</text>
            </template>

            <path v-if="paths[0]" :d="paths[0].area" :fill="`url(#${id})`" />
            <path v-for="s in paths" :key="s.name" :d="s.line" fill="none" :stroke="s.color" stroke-width="3" stroke-linecap="round" />

            <g v-if="hover !== null">
                <line :x1="x(hover)" :x2="x(hover)" :y1="pad.top" :y2="pad.top + plotH" stroke="var(--mbp-ink-muted)" stroke-opacity="0.35" />
                <circle
                    v-for="s in series"
                    :key="s.name"
                    :cx="x(hover)"
                    :cy="y(s.values[hover] ?? 0)"
                    r="4.5"
                    :fill="s.color"
                    stroke="var(--mbp-surface-raised)"
                    stroke-width="2"
                />
            </g>
        </svg>

        <div
            v-if="hover !== null"
            class="pointer-events-none absolute top-2 rounded-lg bg-surface-raised px-3 py-2 text-xs shadow-lg ring-1 ring-line"
            :style="{ left: `${Math.min(78, (x(hover) / W) * 100)}%` }"
        >
            <p class="mb-1 font-semibold">{{ labels[hover] }}</p>
            <p v-for="s in series" :key="s.name" class="flex items-center gap-2">
                <span class="size-2 rounded-full" :style="{ background: s.color }" />
                {{ s.name }}: <strong>{{ format(s.values[hover] ?? 0) }}</strong>
            </p>
        </div>
    </div>
</template>
