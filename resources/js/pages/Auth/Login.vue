<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const tenant = computed(() => page.props.tenant);

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit() {
    form.post('/entrar', {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Entrar" />

    <main class="flex min-h-screen items-center justify-center bg-surface px-4 text-ink">
        <form class="w-full max-w-sm space-y-5 rounded-2xl border border-line bg-surface-raised p-8" @submit.prevent="submit">
            <div>
                <p class="font-display text-3xl font-semibold">{{ tenant?.name }}</p>
                <p class="text-sm text-ink-muted">Entre para acessar o painel.</p>
            </div>

            <div class="space-y-1">
                <label for="email" class="text-sm font-medium">E-mail</label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="username"
                    required
                    autofocus
                    class="w-full rounded-lg border border-line bg-surface px-3 py-2 outline-none focus:border-accent"
                    :aria-invalid="!!form.errors.email"
                    aria-describedby="email-error"
                />
                <p v-if="form.errors.email" id="email-error" class="text-sm text-danger">{{ form.errors.email }}</p>
            </div>

            <div class="space-y-1">
                <label for="password" class="text-sm font-medium">Senha</label>
                <input
                    id="password"
                    v-model="form.password"
                    type="password"
                    autocomplete="current-password"
                    required
                    class="w-full rounded-lg border border-line bg-surface px-3 py-2 outline-none focus:border-accent"
                />
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input v-model="form.remember" type="checkbox" class="accent-[var(--mbp-accent)]" />
                Manter conectado
            </label>

            <button
                type="submit"
                class="w-full rounded-lg bg-accent px-4 py-2.5 font-semibold text-accent-ink disabled:opacity-60"
                :disabled="form.processing"
            >
                {{ form.processing ? 'Entrando…' : 'Entrar' }}
            </button>
        </form>
    </main>
</template>
