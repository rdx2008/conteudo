<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';

const props = defineProps({
    available: { type: Boolean, required: true },
    instance: { type: Object, required: true },
    settings: { type: Object, required: true },
    professionalPhone: { type: String, default: null },
    professionalAlerts: { type: Boolean, required: true },
    templates: { type: Array, required: true },
    variables: { type: Object, required: true },
    logs: { type: Array, required: true },
});

const page = usePage();
const pageErrors = computed(() => page.props.errors ?? {});

/* ── Conexão ─────────────────────────────────────────── */

const state = ref({ ...props.instance });
const qr = ref(null);
const pairingCode = ref(null);
const connecting = ref(false);
const connectError = ref('');
let timer = null;

const stateTone = computed(() => ({ open: 'success', connecting: 'warning' })[state.value.state] ?? 'danger');

function stopPolling() {
    if (timer) {
        clearInterval(timer);
        timer = null;
    }
}

async function requestQr() {
    connectError.value = '';
    connecting.value = true;

    try {
        const { data } = await window.axios.post('/painel/whatsapp/qr');
        state.value = data.instance;
        qr.value = data.qr;
        pairingCode.value = data.pairingCode;

        if (data.instance.state === 'open') {
            finishConnection();
        }
    } catch (error) {
        connectError.value = error.response?.data?.error ?? 'Não foi possível gerar o QR code. Tente de novo.';
        stopPolling();
        connecting.value = false;
    }
}

async function checkState() {
    try {
        const { data } = await window.axios.get('/painel/whatsapp/estado');
        state.value = data.instance;

        if (data.instance.state === 'open') {
            finishConnection();
        }
    } catch {
        // Falha pontual de rede: a próxima rodada tenta de novo.
    }
}

let ticks = 0;

async function connect() {
    await requestQr();

    if (!connecting.value) return;

    stopPolling();
    ticks = 0;

    // Confere o estado a cada 4s; o QR do WhatsApp expira, então renova a cada ~40s.
    timer = setInterval(() => {
        ticks++;

        if (ticks % 10 === 0) {
            requestQr();
        } else {
            checkState();
        }

        if (ticks > 75) {
            stopPolling();
            connecting.value = false;
            qr.value = null;
            connectError.value = 'O QR code expirou. Clique em Conectar para gerar outro.';
        }
    }, 4000);
}

function finishConnection() {
    stopPolling();
    connecting.value = false;
    qr.value = null;
    router.reload({ only: ['instance', 'logs'] });
}

onBeforeUnmount(stopPolling);

function disconnect() {
    if (window.confirm('Desconectar o WhatsApp? As mensagens aos clientes passam a sair só por e-mail.')) {
        router.post('/painel/whatsapp/desconectar', {}, {
            preserveScroll: true,
            onSuccess: () => {
                state.value = { ...props.instance };
            },
        });
    }
}

/* ── Teste ──────────────────────────────────────────── */

const testForm = useForm({ phone: props.professionalPhone ?? '' });

function sendTest() {
    testForm.post('/painel/whatsapp/teste', { preserveScroll: true });
}

/* ── Preferências ───────────────────────────────────── */

const settingsForm = useForm({ ...props.settings });

function saveSettings() {
    settingsForm.put('/painel/whatsapp/avisos', { preserveScroll: true, onSuccess: () => settingsForm.defaults() });
}

const reminderOptions = [
    { value: 0, label: 'Não enviar lembrete' },
    { value: 2, label: '2 horas antes' },
    { value: 3, label: '3 horas antes' },
    { value: 6, label: '6 horas antes' },
    { value: 12, label: '12 horas antes' },
    { value: 24, label: '24 horas antes' },
    { value: 48, label: '48 horas antes' },
];

/* ── Textos ─────────────────────────────────────────── */

const editing = ref(null);
const templateForm = useForm({ body: '' });

function edit(template) {
    editing.value = template.key;
    templateForm.clearErrors();
    templateForm.body = template.body;
}

function saveTemplate(template) {
    templateForm.put(`/painel/whatsapp/mensagens/${template.key}`, {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = null;
        },
    });
}

function resetTemplate(template) {
    if (window.confirm(`Voltar "${template.label}" ao texto padrão?`)) {
        router.delete(`/painel/whatsapp/mensagens/${template.key}`, {
            preserveScroll: true,
            onSuccess: () => {
                editing.value = null;
            },
        });
    }
}

function insertVariable(name) {
    templateForm.body = `${templateForm.body}{${name}}`;
}

const audienceLabel = { customer: 'Para o cliente', professional: 'Para você', admin: 'Para a agência' };

/* ── Histórico ──────────────────────────────────────── */

const openLog = ref(null);
</script>

<template>
    <Head title="WhatsApp" />

    <PainelLayout title="WhatsApp e avisos">
        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0 space-y-6">
                <!-- Conexão -->
                <section class="card" aria-labelledby="conexao">
                    <h2 id="conexao" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Seu WhatsApp</h2>
                    <p class="mb-4 text-sm text-ink-muted">
                        Os avisos aos seus clientes (confirmação, lembrete, cancelamento) saem do seu número. Sem WhatsApp conectado, saem por e-mail.
                    </p>

                    <div v-if="!available" class="rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm" role="alert">
                        O envio por WhatsApp está indisponível no momento. Fale com a agência.
                    </div>

                    <template v-else>
                        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                            <dt class="text-ink-muted">Situação</dt>
                            <dd><StatusBadge :tone="stateTone" :label="state.label" /></dd>
                            <template v-if="state.phone">
                                <dt class="text-ink-muted">Número</dt>
                                <dd class="tabular-nums">{{ state.phone }}</dd>
                            </template>
                            <template v-if="state.connectedAt">
                                <dt class="text-ink-muted">Conectado em</dt>
                                <dd>{{ state.connectedAt }}</dd>
                            </template>
                        </dl>

                        <div v-if="state.state !== 'open'" class="mt-4 space-y-4">
                            <div v-if="qr" class="flex flex-col items-center gap-3 rounded-xl border border-line bg-white p-4 sm:flex-row sm:items-start">
                                <img :src="qr" alt="QR code para conectar o WhatsApp" class="h-56 w-56" />
                                <ol class="list-decimal space-y-1 pl-5 text-sm text-neutral-800">
                                    <li>Abra o WhatsApp no celular.</li>
                                    <li>Toque em <strong>Configurações › Aparelhos conectados</strong>.</li>
                                    <li>Toque em <strong>Conectar um aparelho</strong> e aponte para o código.</li>
                                    <li v-if="pairingCode">Ou conecte com o código <strong class="font-mono">{{ pairingCode }}</strong>.</li>
                                </ol>
                            </div>
                            <p v-else-if="connecting" class="text-sm text-ink-muted" role="status">Gerando QR code…</p>

                            <p v-if="connectError" class="text-sm text-danger" role="alert">{{ connectError }}</p>

                            <button v-if="!connecting" type="button" class="btn-primary" @click="connect">Conectar WhatsApp</button>
                            <p v-else class="text-xs text-ink-muted" role="status">Esperando a leitura do QR code. A tela atualiza sozinha.</p>
                        </div>

                        <div v-else class="mt-4 flex flex-wrap gap-2">
                            <button type="button" class="btn-danger" @click="disconnect">Desconectar</button>
                        </div>

                        <p v-if="pageErrors.whatsapp" class="mt-3 text-sm text-danger" role="alert">{{ pageErrors.whatsapp }}</p>
                    </template>
                </section>

                <!-- Teste -->
                <section v-if="state.state === 'open'" class="card" aria-labelledby="teste">
                    <h2 id="teste" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Mensagem de teste</h2>
                    <form class="flex flex-col gap-3 sm:flex-row sm:items-end" @submit.prevent="sendTest">
                        <div class="flex-1">
                            <Field id="teste-numero" label="Enviar para" :error="testForm.errors.phone" v-slot="{ describedby, invalid }">
                                <input
                                    id="teste-numero"
                                    v-model="testForm.phone"
                                    type="tel"
                                    inputmode="tel"
                                    class="input"
                                    placeholder="(11) 98765-4321"
                                    required
                                    :aria-invalid="invalid"
                                    :aria-describedby="describedby"
                                />
                            </Field>
                        </div>
                        <button type="submit" class="btn-ghost" :disabled="testForm.processing">Enviar teste</button>
                    </form>
                </section>

                <!-- Textos -->
                <section class="card" aria-labelledby="textos">
                    <h2 id="textos" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Mensagens</h2>
                    <p class="mb-4 text-sm text-ink-muted">Ajuste os textos como preferir. Use *asteriscos* para negrito no WhatsApp.</p>

                    <ul class="divide-y divide-line">
                        <li v-for="t in templates" :key="t.key" class="py-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="font-medium">{{ t.label }}</p>
                                    <p class="text-xs text-ink-muted">
                                        {{ audienceLabel[t.audience] }}<span v-if="t.custom"> · personalizada</span>
                                    </p>
                                </div>
                                <button v-if="editing !== t.key" type="button" class="btn-ghost" @click="edit(t)">Editar</button>
                            </div>

                            <p v-if="editing !== t.key" class="mt-2 truncate text-sm text-ink-muted">{{ t.body.replace(/\s+/g, ' ') }}</p>

                            <form v-else class="mt-3 space-y-3" @submit.prevent="saveTemplate(t)">
                                <Field :id="`tpl-${t.key}`" label="Texto" :error="templateForm.errors.body" v-slot="{ describedby, invalid }">
                                    <textarea
                                        :id="`tpl-${t.key}`"
                                        v-model="templateForm.body"
                                        rows="8"
                                        class="input font-mono text-sm"
                                        maxlength="1500"
                                        :aria-invalid="invalid"
                                        :aria-describedby="describedby"
                                    />
                                </Field>
                                <div class="flex flex-wrap gap-1" aria-label="Inserir variável">
                                    <button
                                        v-for="(description, name) in variables"
                                        :key="name"
                                        type="button"
                                        class="rounded-full border border-line px-2 py-0.5 font-mono text-xs hover:border-accent"
                                        :title="description"
                                        @click="insertVariable(name)"
                                    >
                                        {{ '{' + name + '}' }}
                                    </button>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button type="submit" class="btn-primary" :disabled="templateForm.processing">Salvar</button>
                                    <button type="button" class="btn-ghost" @click="editing = null">Cancelar</button>
                                    <button v-if="t.custom" type="button" class="btn-ghost" @click="resetTemplate(t)">Restaurar padrão</button>
                                </div>
                            </form>
                        </li>
                    </ul>
                </section>

                <!-- Histórico -->
                <section class="card" aria-labelledby="historico">
                    <h2 id="historico" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Últimos envios</h2>
                    <div v-if="logs.length" class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="text-xs uppercase tracking-wider text-ink-muted">
                                <tr>
                                    <th scope="col" class="py-2 pr-4 font-semibold">Quando</th>
                                    <th scope="col" class="py-2 pr-4 font-semibold">Mensagem</th>
                                    <th scope="col" class="py-2 pr-4 font-semibold">Para</th>
                                    <th scope="col" class="py-2 font-semibold">Situação</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                <template v-for="log in logs" :key="log.id">
                                    <tr class="cursor-pointer hover:bg-line/40" @click="openLog = openLog === log.id ? null : log.id">
                                        <td class="py-2 pr-4 whitespace-nowrap tabular-nums">{{ log.when }}</td>
                                        <td class="py-2 pr-4">
                                            <button type="button" class="text-left underline-offset-4 hover:underline" :aria-expanded="openLog === log.id">
                                                {{ log.event }}
                                            </button>
                                        </td>
                                        <td class="py-2 pr-4">
                                            {{ log.recipient }}
                                            <span class="block text-xs text-ink-muted">{{ log.channel }}</span>
                                        </td>
                                        <td class="py-2"><StatusBadge :tone="log.tone" :label="log.statusLabel" /></td>
                                    </tr>
                                    <tr v-if="openLog === log.id">
                                        <td colspan="4" class="pb-3">
                                            <p class="whitespace-pre-line rounded-lg bg-line/40 p-3 text-sm">{{ log.body }}</p>
                                            <p v-if="log.error" class="mt-1 text-xs text-danger">{{ log.error }}</p>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="text-sm text-ink-muted">Nenhuma mensagem enviada ainda.</p>
                </section>
            </div>

            <aside class="space-y-6">
                <section class="card" aria-labelledby="avisos">
                    <h2 id="avisos" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Avisos</h2>
                    <form class="space-y-4" @submit.prevent="saveSettings">
                        <label class="flex items-start gap-2 text-sm">
                            <input v-model="settingsForm.notify_customer" type="checkbox" class="mt-0.5 accent-[var(--mbp-accent)]" />
                            <span>Avisar os clientes (recebido, confirmado, cancelado, lembrete)</span>
                        </label>
                        <label class="flex items-start gap-2 text-sm">
                            <input v-model="settingsForm.notify_professional" type="checkbox" class="mt-0.5 accent-[var(--mbp-accent)]" />
                            <span>
                                Me avisar de novos agendamentos e cancelamentos
                                <span class="block text-xs text-ink-muted">
                                    {{ professionalPhone ? `No WhatsApp ${professionalPhone}` : 'Por e-mail' }}{{ professionalAlerts ? ', pelo número da agência.' : '.' }}
                                </span>
                            </span>
                        </label>
                        <Field id="lembrete" label="Lembrete com confirmação de presença" :error="settingsForm.errors.reminder_hours" v-slot="{ describedby, invalid }">
                            <select id="lembrete" v-model.number="settingsForm.reminder_hours" class="input" :aria-invalid="invalid" :aria-describedby="describedby">
                                <option v-for="o in reminderOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                            </select>
                        </Field>
                        <label class="flex items-start gap-2 text-sm">
                            <input v-model="settingsForm.monthly_report" type="checkbox" class="mt-0.5 accent-[var(--mbp-accent)]" />
                            <span>Resumo do mês no dia 1º (atendimentos, faturamento, faltas)</span>
                        </label>
                        <button type="submit" class="btn-primary w-full" :disabled="settingsForm.processing || !settingsForm.isDirty">Salvar</button>
                    </form>
                </section>

                <section class="card space-y-2 text-sm" aria-labelledby="dicas">
                    <h2 id="dicas" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Bom saber</h2>
                    <p>O lembrete leva um link para o cliente <strong>confirmar presença</strong>. Quem confirmar aparece na agenda.</p>
                    <p>As mensagens saem em fila, no máximo algumas por minuto, para o seu número não ser bloqueado.</p>
                    <p>Se o WhatsApp falhar, a mensagem vai para o e-mail do cliente, quando ele tiver um.</p>
                </section>
            </aside>
        </div>
    </PainelLayout>
</template>
