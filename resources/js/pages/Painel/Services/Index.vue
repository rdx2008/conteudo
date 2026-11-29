<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PainelLayout from '../../../layouts/PainelLayout.vue';
import Modal from '../../../components/Modal.vue';
import Field from '../../../components/Field.vue';
import { money, duration } from '../../../composables/format';

defineProps({
    services: { type: Array, required: true },
});

const editingId = ref(null);
const open = ref(false);
const form = useForm({ name: '', description: '', price: '', duration_minutes: 60, is_video: false, is_active: true });

function openForm(service = null) {
    form.clearErrors();
    editingId.value = service?.id ?? null;
    form.defaults({
        name: service?.name ?? '',
        description: service?.description ?? '',
        price: service ? (service.priceCents / 100).toFixed(2) : '',
        duration_minutes: service?.durationMinutes ?? 60,
        is_video: service?.isVideo ?? false,
        is_active: service?.isActive ?? true,
    });
    form.reset();
    open.value = true;
}

function submit() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editingId.value ? form.put(`/painel/servicos/${editingId.value}`, options) : form.post('/painel/servicos', options);
}

function toggle(service) {
    router.put(
        `/painel/servicos/${service.id}`,
        {
            name: service.name,
            description: service.description,
            price: (service.priceCents / 100).toFixed(2),
            duration_minutes: service.durationMinutes,
            is_video: service.isVideo,
            is_active: !service.isActive,
        },
        { preserveScroll: true },
    );
}

function destroy(service) {
    if (window.confirm(`Excluir "${service.name}"?`)) {
        router.delete(`/painel/servicos/${service.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Serviços" />

    <PainelLayout title="Serviços">
        <template #actions>
            <button type="button" class="btn-primary" @click="openForm()">+ Novo serviço</button>
        </template>

        <ul v-if="services.length" class="grid gap-3 md:grid-cols-2">
            <li v-for="s in services" :key="s.id" class="card flex flex-col gap-3" :class="s.isActive ? '' : 'opacity-60'">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="font-medium">{{ s.name }}</p>
                        <p class="text-sm text-ink-muted">{{ s.isVideo ? '📹 Vídeo · ' : '' }}{{ duration(s.durationMinutes) }} · {{ money(s.priceCents) }}</p>
                    </div>
                    <span v-if="!s.isActive" class="rounded-full bg-line px-2 py-0.5 text-xs font-semibold text-ink-muted">Inativo</span>
                </div>
                <p v-if="s.description" class="text-sm text-ink-muted">{{ s.description }}</p>
                <div class="mt-auto flex flex-wrap gap-2">
                    <button type="button" class="btn-ghost py-1.5" @click="openForm(s)">Editar</button>
                    <button type="button" class="btn-ghost py-1.5" @click="toggle(s)">{{ s.isActive ? 'Desativar' : 'Ativar' }}</button>
                    <button type="button" class="btn-danger py-1.5" @click="destroy(s)">Excluir</button>
                </div>
            </li>
        </ul>
        <p v-else class="card text-center text-ink-muted">Nenhum serviço cadastrado. Crie o primeiro para começar a receber agendamentos.</p>

        <Modal :open="open" :title="editingId ? 'Editar serviço' : 'Novo serviço'" @close="open = false">
            <form class="space-y-4" @submit.prevent="submit">
                <Field id="s-nome" label="Nome" :error="form.errors.name" v-slot="{ describedby, invalid }">
                    <input id="s-nome" v-model="form.name" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                </Field>
                <div class="grid grid-cols-2 gap-3">
                    <Field id="s-preco" label="Preço (R$)" :error="form.errors.price" v-slot="{ describedby, invalid }">
                        <input id="s-preco" v-model="form.price" type="number" min="0" step="0.01" inputmode="decimal" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                    <Field id="s-duracao" label="Duração (min)" :error="form.errors.duration_minutes" v-slot="{ describedby, invalid }">
                        <input id="s-duracao" v-model="form.duration_minutes" type="number" min="15" max="600" step="15" class="input" required :aria-invalid="invalid" :aria-describedby="describedby" />
                    </Field>
                </div>
                <Field id="s-desc" label="Descrição" :error="form.errors.description" v-slot="{ describedby }">
                    <textarea id="s-desc" v-model="form.description" rows="3" class="input" :aria-describedby="describedby" />
                </Field>
                <label class="flex items-start gap-2 text-sm">
                    <input v-model="form.is_video" type="checkbox" class="mt-0.5 accent-[var(--mbp-accent)]" @change="form.is_video && ![15, 30].includes(Number(form.duration_minutes)) && (form.duration_minutes = 30)" />
                    <span>Vídeo chamada <span class="block text-xs text-ink-muted">15 ou 30 min, pago com os minutos de vídeo do cliente (módulo Vídeo Chamada).</span></span>
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.is_active" type="checkbox" class="accent-[var(--mbp-accent)]" />
                    Disponível para agendamento
                </label>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" @click="open = false">Cancelar</button>
                    <button type="submit" class="btn-primary" :disabled="form.processing">Salvar</button>
                </div>
            </form>
        </Modal>
    </PainelLayout>
</template>
