<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { money } from '../../../composables/format';

const props = defineProps({
    subscription: { type: Object, required: true },
    due: { type: Object, default: null },
    invoices: { type: Array, required: true },
    referral: { type: Object, required: true },
});

const copied = ref(false);
async function copyLink() {
    try {
        await navigator.clipboard.writeText(props.referral.link);
        copied.value = true;
        setTimeout(() => { copied.value = false; }, 2000);
    } catch (e) {
        window.prompt('Copie o seu link:', props.referral.link);
    }
}

const statusTone = { active: 'success', pending: 'warning', overdue: 'warning', suspended: 'danger', canceled: 'neutral' };
const invoiceTone = { open: 'warning', overdue: 'danger', paid: 'success', canceled: 'neutral' };

function cancel() {
    if (window.confirm(`Cancelar a assinatura? Você continua usando até ${props.subscription.nextChargeDate}. Depois disso o painel e o site saem do ar.`)) {
        router.post('/painel/assinatura/cancelar', {}, { preserveScroll: true });
    }
}

function resume() {
    router.post('/painel/assinatura/retomar', {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Assinatura" />

    <PainelLayout title="Assinatura">
        <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
            <div class="space-y-6">
                <!-- Fatura a pagar -->
                <section
                    v-if="due"
                    class="rounded-2xl border p-5"
                    :class="due.status === 'overdue' ? 'border-danger/40 bg-danger/10' : 'border-accent bg-accent/10'"
                    aria-labelledby="a-pagar"
                >
                    <h2 id="a-pagar" class="font-display text-2xl font-semibold">
                        {{ due.status === 'overdue' ? 'Mensalidade em atraso' : 'Mensalidade em aberto' }}
                    </h2>
                    <p class="mt-1 text-sm">
                        {{ money(due.totalCents) }} · vence em {{ due.dueDate }}
                        <template v-if="due.status === 'overdue' && subscription.status !== 'suspended'">
                            · a conta é suspensa {{ subscription.graceDays }} dias após o vencimento
                        </template>
                    </p>
                    <a :href="due.payUrl" class="btn-primary mt-4">Pagar agora · Pix ou cartão</a>
                </section>

                <!-- Faturas -->
                <section class="card" aria-labelledby="faturas">
                    <h2 id="faturas" class="mb-3 text-sm font-semibold uppercase tracking-widest text-accent">Faturas</h2>
                    <div v-if="invoices.length" class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="text-xs uppercase tracking-wider text-ink-muted">
                                <tr>
                                    <th scope="col" class="py-2 pr-4 font-semibold">Período</th>
                                    <th scope="col" class="py-2 pr-4 font-semibold">Vencimento</th>
                                    <th scope="col" class="py-2 pr-4 font-semibold">Situação</th>
                                    <th scope="col" class="py-2 text-right font-semibold">Valor</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                <tr v-for="i in invoices" :key="i.id">
                                    <td class="py-2 pr-4">
                                        {{ i.period }}
                                        <span class="block font-mono text-xs text-ink-muted">{{ i.number }}</span>
                                    </td>
                                    <td class="py-2 pr-4 tabular-nums">{{ i.dueDate }}</td>
                                    <td class="py-2 pr-4">
                                        <StatusBadge :tone="invoiceTone[i.status]" :label="i.statusLabel" />
                                        <span v-if="i.paidAt" class="block text-xs text-ink-muted">em {{ i.paidAt }}</span>
                                        <a v-if="i.payUrl" :href="i.payUrl" class="block text-xs text-accent underline underline-offset-4">Pagar</a>
                                    </td>
                                    <td class="py-2 text-right tabular-nums">{{ money(i.totalCents) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="text-sm text-ink-muted">Nenhuma fatura ainda.</p>
                </section>
            </div>

            <aside class="space-y-6 max-xl:order-first">
                <section class="card space-y-3 text-sm" aria-labelledby="plano">
                    <h2 id="plano" class="text-sm font-semibold uppercase tracking-widest text-accent">Seu plano</h2>
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-xl font-semibold">{{ subscription.plan ?? 'Sem plano' }}</p>
                        <StatusBadge :tone="statusTone[subscription.status]" :label="subscription.statusLabel" />
                    </div>
                    <p v-if="subscription.priceCents !== null" class="tabular-nums">{{ money(subscription.priceCents) }}/mês</p>
                    <p v-if="subscription.addonsCents > 0" class="text-xs text-ink-muted tabular-nums">+ {{ money(subscription.addonsCents) }}/mês de domínio próprio</p>
                    <p v-if="subscription.nextChargeDate" class="text-ink-muted">
                        {{ subscription.cancelAtPeriodEnd ? 'Acesso até' : 'Próximo vencimento' }}: {{ subscription.nextChargeDate }}
                    </p>

                    <div v-if="subscription.cancelAtPeriodEnd" class="rounded-xl border border-danger/40 bg-danger/10 p-3">
                        <p>Cancelamento agendado para {{ subscription.nextChargeDate }}.</p>
                        <button type="button" class="btn-ghost mt-2 w-full" @click="resume">Desfazer cancelamento</button>
                    </div>
                    <button v-else-if="subscription.canCancel" type="button" class="w-full pt-2 text-left text-xs text-ink-muted underline underline-offset-4" @click="cancel">
                        Cancelar assinatura
                    </button>
                </section>
            </aside>
        </div>

        <section class="card mt-6" aria-labelledby="indique">
            <h2 id="indique" class="text-sm font-semibold uppercase tracking-widest text-accent">Indique e ganhe</h2>
            <p class="mt-1 max-w-2xl text-sm text-ink-muted">
                Quem se cadastrar pelo seu link ganha <strong class="text-ink">{{ money(referral.discountCents) }}</strong> de desconto na 1ª mensalidade.
                Quando ela pagar, você ganha <strong class="text-ink">{{ money(referral.rewardCents) }}</strong> de crédito, abatido da sua próxima mensalidade.
            </p>
            <div class="mt-4 flex flex-wrap items-center gap-2">
                <input :value="referral.link" readonly class="input min-w-0 flex-1" aria-label="Seu link de indicação" @focus="$event.target.select()" />
                <button type="button" class="btn-primary" @click="copyLink">{{ copied ? 'Copiado!' : 'Copiar link' }}</button>
            </div>
            <dl class="mt-4 grid grid-cols-3 gap-4 text-center">
                <div><dt class="text-xs text-ink-muted">Indicações</dt><dd class="text-2xl font-semibold tabular-nums">{{ referral.referred }}</dd></div>
                <div><dt class="text-xs text-ink-muted">Que já pagaram</dt><dd class="text-2xl font-semibold tabular-nums">{{ referral.paid }}</dd></div>
                <div><dt class="text-xs text-ink-muted">Crédito disponível</dt><dd class="text-2xl font-semibold tabular-nums">{{ money(referral.creditCents) }}</dd></div>
            </dl>
        </section>
    </PainelLayout>
</template>
