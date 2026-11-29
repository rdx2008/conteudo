<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Modal from '../../../components/Modal.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({
    customers: { type: Object, required: true },
    filters: { type: Object, required: true },
});

const search = ref(props.filters.busca ?? '');
let timer;
watch(search, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get('/painel/clientes', { busca: value || undefined }, { preserveState: true, replace: true }), 300);
});

const creating = ref(false);
const form = useForm({ name: '', email: '', phone: '', notes: '' });

function submit() {
    form.post('/painel/clientes', { onSuccess: () => (creating.value = false) });
}
</script>

<template>
    <Head title="Clientes" />

    <PainelLayout title="Clientes">
        <template #actions>
            <button type="button" class="btn-primary" @click="(form.reset(), form.clearErrors(), (creating = true))">+ Novo cliente</button>
        </template>

        <label for="busca" class="sr-only">Buscar cliente</label>
        <input id="busca" v-model="search" type="search" placeholder="Buscar por nome, e-mail ou telefone" class="input mb-4 max-w-md" />

        <div class="card overflow-x-auto p-0">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-line text-xs uppercase tracking-wider text-ink-muted">
                    <tr>
                        <th scope="col" class="px-5 py-3 font-semibold">Nome</th>
                        <th scope="col" class="px-5 py-3 font-semibold max-sm:hidden">Contato</th>
                        <th scope="col" class="px-5 py-3 text-right font-semibold">Agendamentos</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="c in customers.data" :key="c.id" class="hover:bg-surface">
                        <td class="px-5 py-3">
                            <Link :href="`/painel/clientes/${c.id}`" class="font-medium underline-offset-4 hover:underline">{{ c.name }}</Link>
                            <span v-if="c.isBlocked" class="ml-2 rounded-full bg-danger/15 px-2 py-0.5 text-xs font-semibold text-danger">Bloqueado</span>
                        </td>
                        <td class="px-5 py-3 text-ink-muted max-sm:hidden">{{ [c.phone, c.email].filter(Boolean).join(' · ') }}</td>
                        <td class="px-5 py-3 text-right tabular-nums">{{ c.bookingsCount }}</td>
                    </tr>
                    <tr v-if="!customers.data.length">
                        <td colspan="3" class="px-5 py-8 text-center text-ink-muted">
                            {{ filters.busca ? 'Nenhum cliente encontrado.' : 'Nenhum cliente ainda. Eles entram aqui ao agendar pelo site ou quando você cadastra.' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav v-if="customers.last_page > 1" class="mt-4 flex flex-wrap gap-1" aria-label="Paginação">
            <template v-for="link in customers.links" :key="link.label">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-state
                    class="rounded-lg border px-3 py-1.5 text-sm"
                    :class="link.active ? 'border-accent bg-accent text-accent-ink' : 'border-line hover:border-accent'"
                    :aria-current="link.active ? 'page' : undefined"
                    v-html="link.label"
                />
            </template>
        </nav>

        <Modal :open="creating" title="Novo cliente" @close="creating = false">
            <form class="space-y-4" @submit.prevent="submit">
                <Field id="c-nome" label="Nome" :error="form.errors.name" v-slot="{ describedby, invalid }">
                    <input id="c-nome" v-model="form.name" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>
                <Field id="c-tel" label="WhatsApp" :error="form.errors.phone" v-slot="{ describedby, invalid }">
                    <input id="c-tel" v-model="form.phone" type="tel" class="input" :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>
                <Field id="c-email" label="E-mail" :error="form.errors.email" v-slot="{ describedby, invalid }">
                    <input id="c-email" v-model="form.email" type="email" class="input" :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>
                <Field id="c-obs" label="Observações" :error="form.errors.notes" v-slot="{ describedby }">
                    <textarea id="c-obs" v-model="form.notes" rows="3" class="input" :aria-describedby="describedby" />
                </Field>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="creating = false">Cancelar</button>
                    <button type="submit" class="btn-primary" :disabled="form.processing">Salvar</button>
                </div>
            </form>
        </Modal>
    </PainelLayout>
</template>
