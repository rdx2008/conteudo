<script setup>
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import LineChart from '../../../components/charts/LineChart.vue';
import BarChart from '../../../components/charts/BarChart.vue';

const props = defineProps({
    days: { type: Number, required: true },
    presets: { type: Array, required: true },
    stats: { type: Object, required: true },
    published: { type: Boolean, required: true },
    boosted: { type: Boolean, required: true },
});

const pick = (d) => router.get('/painel/anuncio/desempenho', { dias: d }, { preserveScroll: true });

const t = computed(() => props.stats.totals);
const cards = computed(() => [
    { label: 'Visitas ao anúncio', value: t.value.views },
    { label: 'Cliques no WhatsApp', value: t.value.whatsapp },
    { label: 'Cliques em Agendar', value: t.value.booking },
    { label: 'Agendamentos vindos do diretório', value: t.value.bookings },
]);

const hourLabels = Array.from({ length: 24 }, (_, h) => `${String(h).padStart(2, '0')}h`);
const peak = computed(() => (props.stats.peakHour === null ? null : `${String(props.stats.peakHour).padStart(2, '0')}h`));
const vsCity = computed(() => {
    const avg = props.stats.cityAverage;
    if (avg === null || avg === 0) return null;
    return Math.round(((t.value.views - avg) / avg) * 100);
});
</script>

<template>
    <Head title="Desempenho do anúncio" />

    <PainelLayout title="Desempenho do anúncio">
        <template #actions>
            <Link href="/painel/anuncio" class="btn-ghost">← Anúncio</Link>
            <div class="flex gap-1" role="group" aria-label="Período">
                <button v-for="d in presets" :key="d" type="button" class="btn-ghost py-1.5" :class="d === days ? 'border-accent text-accent' : ''" :aria-pressed="d === days" @click="pick(d)">{{ d }} dias</button>
            </div>
        </template>

        <p v-if="!published" class="card mb-6 text-sm text-ink-muted">Seu anúncio ainda não está publicado, por isso não há visitas para contar. Publique em <Link href="/painel/anuncio" class="text-accent underline underline-offset-4">Anúncio no diretório</Link>.</p>

        <section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Resumo">
            <div v-for="c in cards" :key="c.label" class="card">
                <p class="text-3xl font-semibold tabular-nums">{{ c.value }}</p>
                <p class="mt-1 text-xs text-ink-muted">{{ c.label }}</p>
            </div>
        </section>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <section class="card min-w-0" aria-labelledby="serie">
                <h2 id="serie" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Visitas e contatos por dia</h2>
                <LineChart
                    :labels="stats.labels"
                    :series="[
                        { name: 'Visitas', color: 'var(--mbp-accent)', values: stats.views },
                        { name: 'Contatos', color: 'var(--mbp-success)', values: stats.contacts },
                    ]"
                    :height="260"
                />
                <p class="mt-2 text-xs text-ink-muted">Contatos = cliques no WhatsApp + cliques em Agendar. Robôs e prévias de link não entram na conta.</p>
            </section>

            <section class="card min-w-0" aria-labelledby="funil">
                <h2 id="funil" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">De visita a contato</h2>
                <p class="text-4xl font-semibold tabular-nums">{{ t.conversion.toLocaleString('pt-BR') }}%</p>
                <p class="text-sm text-ink-muted">das visitas viraram um contato ({{ t.contacts }} de {{ t.views }}).</p>

                <div v-if="stats.cityAverage !== null" class="mt-5 rounded-xl bg-surface p-4 text-sm">
                    <p class="font-medium">Na sua cidade</p>
                    <p class="mt-1 text-ink-muted">Cada anúncio recebeu em média <strong class="text-ink">{{ stats.cityAverage }}</strong> visitas no período
                        ({{ stats.cityCount }} anúncios).
                        <template v-if="vsCity !== null">O seu está
                            <strong :class="vsCity >= 0 ? 'text-success' : 'text-danger'">{{ Math.abs(vsCity) }}% {{ vsCity >= 0 ? 'acima' : 'abaixo' }}</strong>.</template>
                    </p>
                </div>
                <p v-else class="mt-5 text-xs text-ink-muted">A comparação com a cidade aparece quando houver pelo menos 3 anúncios publicados nela.</p>

                <div v-if="!boosted && published" class="mt-5 rounded-xl border border-accent/40 p-4 text-sm">
                    <p class="font-medium">✦ Quer mais visitas?</p>
                    <p class="mt-1 text-ink-muted">O destaque coloca seu anúncio no início da lista e nos círculos do topo.</p>
                    <Link href="/painel/anuncio" class="btn-primary mt-3 inline-flex">Ver planos de destaque</Link>
                </div>
            </section>
        </div>

        <section class="card mt-6 min-w-0" aria-labelledby="horas">
            <h2 id="horas" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Horários de mais visitas</h2>
            <p class="mb-3 text-xs text-ink-muted">
                <template v-if="peak">Seu perfil é mais visto por volta das <strong class="text-ink">{{ peak }}</strong>. Vale deixar o “Disponível agora” ligado nessa faixa.</template>
                <template v-else>Ainda sem visitas no período.</template>
            </p>
            <BarChart :labels="hourLabels" :values="stats.hours" :height="220" />
        </section>
    </PainelLayout>
</template>
