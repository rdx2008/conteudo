<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Field from '../../../components/Field.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { money } from '../../../composables/format';

const props = defineProps({
    account: { type: Object, required: true },
    orders: { type: Array, required: true },
    openOrders: { type: Number, required: true },
});

const keyForm = useForm({ api_key: '' });
const replacing = ref(!props.account.connected);

function connect() {
    keyForm.post('/painel/pagamentos/conta', {
        preserveScroll: true,
        onSuccess: () => {
            keyForm.reset();
            replacing.value = false;
        },
    });
}

const methods = useForm({
    pix_enabled: props.account.pixEnabled,
    card_enabled: props.account.cardEnabled,
    foreign_payers: props.account.foreignPayers,
});

function saveMethods() {
    methods.put('/painel/pagamentos/metodos', { preserveScroll: true, onSuccess: () => methods.defaults() });
}

const discretion = useForm({ discreet_billing: props.account.discreetBilling, billing_label: props.account.billingLabel });

function saveDiscretion() {
    discretion.put('/painel/pagamentos/discricao', { preserveScroll: true, onSuccess: () => discretion.defaults() });
}

function disconnect() {
    if (window.confirm('Desconectar a conta Asaas? O site para de cobrar online até você conectar de novo.')) {
        router.delete('/painel/pagamentos/conta', { preserveScroll: true });
    }
}

const orderTone = { open: 'warning', paid: 'success', canceled: 'neutral' };
</script>

<template>
    <Head title="Pagamentos" />

    <PainelLayout title="Pagamentos">
        <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
            <div class="space-y-6">
                <!-- Conta Asaas -->
                <section class="card" aria-labelledby="conta">
                    <h2 id="conta" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Conta Asaas</h2>
                    <p class="mb-4 text-sm text-ink-muted">
                        Os pagamentos dos seus clientes caem direto na sua conta Asaas. A plataforma não retém valor nem cobra comissão.
                    </p>

                    <div v-if="account.connected" class="space-y-3">
                        <div
                            v-if="account.lastError"
                            class="rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm"
                            role="alert"
                        >
                            <p class="font-semibold">Cobrança online bloqueada</p>
                            <p>{{ account.lastError }} ({{ account.lastErrorAt }}). Gere uma nova chave no Asaas e conecte de novo.</p>
                        </div>

                        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                            <dt class="text-ink-muted">Situação</dt>
                            <dd>
                                <StatusBadge :tone="account.canCharge ? 'success' : 'danger'" :label="account.canCharge ? 'Recebendo' : 'Bloqueada'" />
                            </dd>
                            <dt class="text-ink-muted">Ambiente</dt>
                            <dd>
                                {{ account.environmentLabel }}
                                <span v-if="account.environment === 'sandbox'" class="text-ink-muted">· cobranças de teste, sem dinheiro real</span>
                            </dd>
                            <template v-if="account.accountName">
                                <dt class="text-ink-muted">Conta</dt>
                                <dd>{{ account.accountName }}</dd>
                            </template>
                            <dt class="text-ink-muted">Chave</dt>
                            <dd class="font-mono">••••{{ account.keyHint }}</dd>
                            <dt class="text-ink-muted">Conectada em</dt>
                            <dd>{{ account.validatedAt }}</dd>
                        </dl>

                        <div class="flex flex-wrap gap-2 pt-2">
                            <button type="button" class="btn-ghost" @click="replacing = !replacing">{{ replacing ? 'Manter chave atual' : 'Trocar chave' }}</button>
                            <button type="button" class="btn-danger" @click="disconnect">Desconectar</button>
                        </div>
                    </div>

                    <form v-if="replacing" class="mt-4 space-y-3" @submit.prevent="connect">
                        <Field
                            id="asaas-chave"
                            label="Chave de API do Asaas"
                            hint="No Asaas: Integrações › Chaves de API. Ela é guardada criptografada e depois só aparecem os 4 últimos caracteres."
                            :error="keyForm.errors.api_key"
                            v-slot="{ describedby, invalid }"
                        >
                            <input
                                id="asaas-chave"
                                v-model="keyForm.api_key"
                                type="password"
                                autocomplete="off"
                                spellcheck="false"
                                class="input font-mono"
                                placeholder="$aact_..."
                                required
                                :aria-invalid="invalid"
                                :aria-describedby="describedby"
                            />
                        </Field>
                        <button type="submit" class="btn-primary" :disabled="keyForm.processing">
                            {{ keyForm.processing ? 'Validando com o Asaas…' : 'Conectar conta' }}
                        </button>
                        <p class="text-xs text-ink-muted">
                            Ao conectar, a plataforma confere a chave, descobre se é sandbox ou produção e cadastra sozinha o aviso de pagamento na sua conta.
                        </p>
                    </form>
                </section>

                <!-- Pedidos -->
                <section class="card" aria-labelledby="pedidos">
                    <h2 id="pedidos" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">
                        Últimos pedidos <span v-if="openOrders" class="text-ink-muted normal-case tracking-normal">· {{ openOrders }} aguardando</span>
                    </h2>
                    <div v-if="orders.length" class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="text-xs uppercase tracking-wider text-ink-muted">
                                <tr>
                                    <th scope="col" class="py-2 pr-4 font-semibold">Pedido</th>
                                    <th scope="col" class="py-2 pr-4 font-semibold">Cliente</th>
                                    <th scope="col" class="py-2 pr-4 font-semibold">Situação</th>
                                    <th scope="col" class="py-2 text-right font-semibold">Valor</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                <tr v-for="o in orders" :key="o.id">
                                    <td class="py-2 pr-4">
                                        <span class="font-mono">{{ o.number }}</span>
                                        <span class="block text-xs text-ink-muted">{{ o.paidAt ? `pago ${o.paidAt}` : o.createdAt }}</span>
                                    </td>
                                    <td class="py-2 pr-4">
                                        {{ o.customer }}
                                        <span v-if="o.methods.length" class="block text-xs text-ink-muted">{{ o.methods.join(', ') }}</span>
                                    </td>
                                    <td class="py-2 pr-4"><StatusBadge :tone="orderTone[o.status]" :label="o.statusLabel" /></td>
                                    <td class="py-2 text-right tabular-nums">{{ money(o.totalCents) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="text-sm text-ink-muted">Nenhum pedido ainda.</p>
                </section>
            </div>

            <aside class="space-y-6">
                <section class="card" aria-labelledby="metodos">
                    <h2 id="metodos" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Formas aceitas</h2>
                    <form class="space-y-3" @submit.prevent="saveMethods">
                        <label class="flex items-center gap-2 text-sm">
                            <input v-model="methods.pix_enabled" type="checkbox" class="accent-[var(--mbp-accent)]" />
                            Pix
                        </label>
                        <label class="flex items-center gap-2 text-sm">
                            <input v-model="methods.card_enabled" type="checkbox" class="accent-[var(--mbp-accent)]" />
                            Cartão de crédito (página segura do Asaas)
                        </label>
                        <label class="flex items-start gap-2 text-sm" :class="{ 'opacity-50': !methods.card_enabled }">
                            <input v-model="methods.foreign_payers" type="checkbox" class="mt-1 accent-[var(--mbp-accent)]" :disabled="!methods.card_enabled" />
                            <span>
                                Aceitar estrangeiro sem CPF (no cartão)
                                <span class="block text-xs text-ink-muted">Antes, peça ao Asaas para liberar "Pagadores estrangeiros" na sua conta. Sem a liberação, o cliente é orientado a pagar no atendimento.</span>
                            </span>
                        </label>
                        <p v-if="!methods.pix_enabled && !methods.card_enabled" class="text-xs text-danger">Com as duas desligadas, o site não cobra online.</p>
                        <button type="submit" class="btn-primary w-full" :disabled="methods.processing || !methods.isDirty">Salvar</button>
                    </form>
                </section>

                <section class="card" aria-labelledby="discreta">
                    <h2 id="discreta" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Cobrança discreta</h2>
                    <p class="mb-3 text-xs text-ink-muted">O que o cliente vê no Pix, no comprovante e na página de pagamento.</p>
                    <form class="space-y-3" @submit.prevent="saveDiscretion">
                        <label class="flex items-start gap-2 text-sm">
                            <input v-model="discretion.discreet_billing" type="checkbox" class="mt-1 accent-[var(--mbp-accent)]" />
                            <span>Não mostrar o nome do serviço na cobrança</span>
                        </label>
                        <Field v-if="discretion.discreet_billing" id="pg-texto" label="Texto da cobrança" :error="discretion.errors.billing_label">
                            <input id="pg-texto" v-model="discretion.billing_label" type="text" maxlength="40" class="input" :placeholder="account.defaultBillingLabel" />
                        </Field>
                        <p class="rounded-lg bg-surface p-3 text-xs">
                            O cliente vê:
                            <strong class="block pt-1 text-sm">{{ discretion.discreet_billing ? `${discretion.billing_label || account.defaultBillingLabel} · Pedido 7KQ2M9XA` : 'Massagem relaxante em 12/12/2026 15:00' }}</strong>
                        </p>
                        <p class="text-xs text-ink-muted">
                            Na fatura do cartão aparece o nome da sua conta Asaas. Para ficar discreto também lá, use um nome comercial neutro no Asaas
                            (Minha conta › Dados comerciais).
                        </p>
                        <button type="submit" class="btn-primary w-full" :disabled="discretion.processing || !discretion.isDirty">Salvar</button>
                    </form>
                </section>

                <section class="card space-y-2 text-sm" aria-labelledby="como">
                    <h2 id="como" class="mb-1 text-sm font-semibold uppercase tracking-widest text-accent">Como funciona</h2>
                    <p>Com a conta conectada, o link do agendamento ganha o botão <strong>Pagar agora</strong>.</p>
                    <p>
                        Para exigir pagamento antes de confirmar o horário, ligue <strong>Exigir pagamento antecipado</strong> em
                        <a href="/painel/horarios" class="underline underline-offset-4">Horários › Regras</a>.
                    </p>
                    <p>Pagamento que chega depois de o horário expirar vira crédito para o cliente.</p>
                </section>
            </aside>
        </div>
    </PainelLayout>
</template>
