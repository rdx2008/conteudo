<script setup>
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';

const props = defineProps({
    settings: { type: Object, required: true },
    graceOptions: { type: Array, required: true },
    platformWhatsApp: { type: Boolean, required: true },
    hasOwnWhatsApp: { type: Boolean, required: true },
    history: { type: Array, required: true },
    openUrl: { type: String, default: null },
});

const form = useForm({ ...props.settings });

function save() {
    form.put('/painel/seguranca', { preserveScroll: true, onSuccess: () => form.defaults() });
}

const contact = computed(() => form.contact_name || 'seu contato');
const deadline = computed(() => {
    const total = 16 * 60 + Number(form.grace_minutes);
    return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
});
const client = computed(() => (form.share_client_phone ? 'Carlos · (11) 98765-4321' : 'Carlos'));

const STATUS = {
    ok: ['success', 'Tudo bem'],
    open: ['warning', 'Acompanhando'],
    alert: ['danger', 'Alerta enviado'],
    help: ['danger', 'Pediu ajuda'],
};
</script>

<template>
    <Head title="Segurança" />

    <PainelLayout title="Segurança">
        <div v-if="openUrl" class="mb-6 flex flex-wrap items-center gap-3 rounded-xl border border-accent/50 bg-accent/10 p-4">
            <span class="text-sm"><strong>Atendimento em andamento.</strong> {{ contact }} está acompanhando.</span>
            <a :href="openUrl" class="btn-primary ml-auto">Terminei ou preciso de ajuda</a>
        </div>

        <div class="grid gap-6 xl:grid-cols-[1fr_24rem]">
            <section class="card" aria-labelledby="contato">
                <h2 id="contato" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Contato de confiança</h2>
                <p class="mb-5 text-sm text-ink-muted">
                    Uma pessoa de confiança (amiga, familiar) acompanha cada atendimento pelo WhatsApp. Se você não avisar que terminou, ela recebe um alerta.
                </p>

                <form class="space-y-5" @submit.prevent="save">
                    <label class="flex items-center gap-2 text-sm font-medium">
                        <input v-model="form.enabled" type="checkbox" class="accent-[var(--mbp-accent)]" />
                        Ligar o contato de confiança
                    </label>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <Field id="sg-nome" label="Nome do contato" :error="form.errors.contact_name">
                            <input id="sg-nome" v-model="form.contact_name" type="text" maxlength="40" class="input" placeholder="Ex.: Júlia" :disabled="!form.enabled" />
                        </Field>
                        <Field id="sg-tel" label="WhatsApp do contato" :error="form.errors.contact_phone">
                            <input id="sg-tel" v-model="form.contact_phone" type="tel" inputmode="tel" maxlength="20" class="input" placeholder="(11) 98765-4321" :disabled="!form.enabled" />
                        </Field>
                        <Field id="sg-folga" label="Alerta se eu não confirmar em" hint="Contado a partir do horário de término." :error="form.errors.grace_minutes">
                            <select id="sg-folga" v-model.number="form.grace_minutes" class="input" :disabled="!form.enabled">
                                <option v-for="m in graceOptions" :key="m" :value="m">{{ m }} minutos</option>
                            </select>
                        </Field>
                        <Field id="sg-local" label="Onde costumo atender (opcional)" hint="Vai junto no alerta. Ex.: Rua X, 100, ap. 52." :error="form.errors.place">
                            <input id="sg-local" v-model="form.place" type="text" maxlength="160" class="input" :disabled="!form.enabled" />
                        </Field>
                    </div>

                    <label class="flex items-start gap-2 text-sm">
                        <input v-model="form.share_client_phone" type="checkbox" class="mt-1 accent-[var(--mbp-accent)]" :disabled="!form.enabled" />
                        <span>Enviar também o telefone do cliente para o contato <span class="block text-xs text-ink-muted">Sem isso, vai só o primeiro nome.</span></span>
                    </label>

                    <p v-if="!platformWhatsApp" class="rounded-lg border border-accent/40 bg-accent/10 p-3 text-xs">
                        O WhatsApp da plataforma ainda não está conectado. Os avisos ficam registrados, mas só saem quando ele estiver ligado.
                    </p>
                    <p v-if="!hasOwnWhatsApp" class="rounded-lg border border-accent/40 bg-accent/10 p-3 text-xs">
                        Seu WhatsApp não está no cadastro: o link para confirmar vai para o seu e-mail. Também dá para confirmar por aqui, no painel.
                    </p>

                    <button type="submit" class="btn-primary" :disabled="form.processing || !form.isDirty">Salvar</button>
                </form>
            </section>

            <aside class="space-y-6">
                <section class="card space-y-3 text-sm" aria-labelledby="como">
                    <h2 id="como" class="text-sm font-semibold uppercase tracking-widest text-accent">Como funciona</h2>
                    <ol class="space-y-3">
                        <li><strong>1. Começou o atendimento:</strong> {{ contact }} recebe o horário e o cliente. Você recebe um link.</li>
                        <li><strong>2. Terminou:</strong> toque em <em>Terminei, está tudo bem</em> (ou marque como concluído na agenda).</li>
                        <li><strong>3. Não confirmou a tempo:</strong> {{ contact }} recebe um alerta para falar com você.</li>
                        <li><strong>Precisou de ajuda?</strong> No mesmo link, <em>Preciso de ajuda</em> avisa na hora.</li>
                    </ol>
                    <div class="rounded-lg bg-surface p-3 text-xs">
                        <p class="mb-1 font-semibold">{{ contact }} recebe:</p>
                        <p class="whitespace-pre-line">🛡️ Atendimento começou agora.
🕐 15:00 às 16:00
👤 Cliente: {{ client }}
Se não houver confirmação até {{ deadline }}, chega um alerta.</p>
                    </div>
                    <p class="text-xs text-ink-muted">Só atendimentos confirmados são acompanhados. O cliente não fica sabendo.</p>
                </section>

                <section v-if="history.length" class="card" aria-labelledby="hist">
                    <h2 id="hist" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Últimos atendimentos</h2>
                    <ul class="divide-y divide-line text-sm">
                        <li v-for="h in history" :key="h.id" class="flex items-center justify-between gap-3 py-2">
                            <span>{{ h.when }} · {{ h.client }}</span>
                            <StatusBadge :tone="STATUS[h.status][0]" :label="STATUS[h.status][1]" />
                        </li>
                    </ul>
                </section>
            </aside>
        </div>
    </PainelLayout>
</template>
