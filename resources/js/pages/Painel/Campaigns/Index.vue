<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({
    reactivation: { type: Object, required: true },
    segments: { type: Array, required: true },
    whatsappConnected: { type: Boolean, required: true },
    sentToday: { type: Boolean, required: true },
    limits: { type: Object, required: true },
    history: { type: Array, required: true },
});

const reactForm = useForm({ enabled: props.reactivation.enabled, days: props.reactivation.days });
const saveReactivation = () => reactForm.put('/painel/campanhas/reativacao', { preserveScroll: true });
function toggle() {
    reactForm.enabled = !reactForm.enabled;
    saveReactivation();
}

const firstWithPeople = props.segments.find((s) => s.count > 0)?.key ?? props.segments[0].key;
const form = useForm({
    segment: firstWithPeople,
    body: 'Olá, {cliente}! Tenho horários livres esta semana. Quer reservar o seu? {link}',
});

const selected = computed(() => props.segments.find((s) => s.key === form.segment));
const total = computed(() => Math.min(selected.value?.count ?? 0, props.limits.perCampaign));
const remaining = computed(() => 800 - form.body.length);
const canSend = computed(() => props.whatsappConnected && !props.sentToday && total.value > 0 && form.body.trim().length >= 10);

const sending = ref(false);
function send() {
    if (!window.confirm(`Enviar esta mensagem para ${total.value} ${total.value === 1 ? 'cliente' : 'clientes'} pelo seu WhatsApp?`)) return;
    sending.value = true;
    form.post('/painel/campanhas', { preserveScroll: true, onFinish: () => { sending.value = false; } });
}
</script>

<template>
    <Head title="Campanhas" />

    <PainelLayout title="Campanhas">
        <p v-if="!whatsappConnected" class="card mb-6 text-sm">
            Conecte o seu WhatsApp para enviar campanhas e convites. <Link href="/painel/whatsapp" class="text-accent underline underline-offset-4">Conectar agora</Link>
        </p>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <section class="card min-w-0" aria-labelledby="nova">
                <h2 id="nova" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Nova campanha</h2>
                <p class="mb-4 text-sm text-ink-muted">Uma mensagem para um grupo de clientes, pelo seu WhatsApp. Só recebe quem aceitou receber avisos, e cada mensagem leva um link para parar de receber.</p>

                <form class="space-y-4" @submit.prevent="send">
                    <Field id="c-seg" label="Para quem" :error="form.errors.segment" v-slot="{ describedby }">
                        <select id="c-seg" v-model="form.segment" class="input" :aria-describedby="describedby">
                            <option v-for="s in segments" :key="s.key" :value="s.key">{{ s.label }} ({{ s.count }})</option>
                        </select>
                    </Field>

                    <Field id="c-body" label="Mensagem" hint="Use {cliente} para o primeiro nome, {profissional} para o seu nome e {link} para o seu agendamento." :error="form.errors.body" v-slot="{ describedby }">
                        <textarea id="c-body" v-model="form.body" rows="6" maxlength="800" class="input" :aria-describedby="describedby" />
                    </Field>
                    <p class="-mt-2 text-right text-xs text-ink-muted">{{ remaining }} caracteres restantes</p>

                    <div class="flex flex-wrap items-center gap-4">
                        <button type="submit" class="btn-primary" :disabled="!canSend || sending">{{ sending ? 'Enviando…' : `Enviar para ${total} ${total === 1 ? 'cliente' : 'clientes'}` }}</button>
                        <p v-if="sentToday" class="text-sm text-ink-muted">Você já enviou uma campanha hoje. Volte amanhã.</p>
                        <p v-else-if="total === 0" class="text-sm text-ink-muted">Ninguém neste grupo pode receber agora.</p>
                    </div>
                </form>

                <ul class="mt-6 space-y-1 rounded-xl bg-surface p-4 text-xs text-ink-muted">
                    <li>• No máximo {{ limits.perCampaign }} clientes por campanha e uma campanha por dia, para proteger o seu número de bloqueio.</li>
                    <li>• Quem recebeu uma mensagem de campanha ou convite só recebe outra depois de {{ limits.cooldownDays }} dias.</li>
                    <li>• Clientes bloqueadas, que pediram para sair ou sem aceite de WhatsApp ficam de fora.</li>
                </ul>
            </section>

            <section class="card min-w-0" aria-labelledby="reativa">
                <h2 id="reativa" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Reativação automática</h2>
                <p class="text-sm text-ink-muted">Todo dia de manhã, um convite para voltar vai para quem está sem atendimento há um tempo (até {{ limits.reactivationPerDay }} por dia). Você pode editar o texto em <Link href="/painel/whatsapp" class="text-accent underline underline-offset-4">WhatsApp</Link>.</p>

                <div class="mt-4 flex items-center justify-between gap-3 rounded-xl border border-line p-3">
                    <span class="text-sm font-medium">{{ reactForm.enabled ? 'Ligada' : 'Desligada' }}</span>
                    <button type="button" role="switch" :aria-checked="reactForm.enabled" class="btn-ghost py-1.5" :disabled="reactForm.processing" @click="toggle">{{ reactForm.enabled ? 'Desligar' : 'Ligar' }}</button>
                </div>

                <Field id="r-days" label="Convidar quem está sem atendimento há" class="mt-4" v-slot="{ describedby }">
                    <select id="r-days" v-model="reactForm.days" class="input" :aria-describedby="describedby" @change="saveReactivation">
                        <option v-for="d in reactivation.options" :key="d" :value="d">{{ d }} dias ou mais</option>
                    </select>
                </Field>
                <p class="mt-3 text-sm"><strong>{{ reactivation.eligible }}</strong> {{ reactivation.eligible === 1 ? 'cliente receberia' : 'clientes receberiam' }} o convite agora.</p>
            </section>
        </div>

        <section class="card mt-6 min-w-0" aria-labelledby="hist">
            <h2 id="hist" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Campanhas enviadas</h2>
            <p v-if="!history.length" class="text-sm text-ink-muted">Nenhuma campanha ainda.</p>
            <ul v-else class="divide-y divide-line">
                <li v-for="c in history" :key="c.id" class="py-3">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                        <strong>{{ c.date }}</strong>
                        <span class="text-ink-muted">{{ c.segment }}</span>
                        <span class="ml-auto tabular-nums text-xs text-ink-muted">{{ c.total }} clientes · {{ c.sent }} enviadas · {{ c.queued }} na fila · {{ c.failed }} falhas</span>
                    </div>
                    <p class="mt-1 whitespace-pre-line text-sm text-ink-muted">{{ c.body }}</p>
                </li>
            </ul>
        </section>
    </PainelLayout>
</template>
