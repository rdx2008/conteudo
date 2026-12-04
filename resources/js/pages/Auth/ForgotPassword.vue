<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthShell from '../../components/auth/AuthShell.vue';

defineProps({
    status: { type: String, default: null },
});

const form = useForm({ email: '' });

function submit() {
    form.post('/esqueci-a-senha', { preserveScroll: true });
}
</script>

<template>
    <AuthShell title="Esqueci minha senha">
        <form @submit.prevent="submit">
            <p class="lx-login__kicker">Painel</p>
            <h1 class="lx-login__title">Esqueceu a senha?</h1>
            <p class="lx-login__lead">Acontece. Informe o e-mail que você usa para entrar e mandamos um link para criar uma nova.</p>

            <p v-if="status" class="lx-login__status" role="status">{{ status }}</p>

            <div class="lx-login__field">
                <label for="email">E-mail</label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="username"
                    inputmode="email"
                    required
                    autofocus
                    :aria-invalid="!!form.errors.email"
                    :aria-describedby="form.errors.email ? 'email-error' : undefined"
                />
                <p v-if="form.errors.email" id="email-error" class="lx-login__error" role="alert">{{ form.errors.email }}</p>
            </div>

            <button type="submit" class="lx-login__submit" :disabled="form.processing">
                {{ form.processing ? 'Enviando…' : 'Enviar link' }}
                <span aria-hidden="true">→</span>
            </button>

            <p class="lx-login__foot">
                <Link href="/entrar">← Voltar para o login</Link>
            </p>
        </form>
    </AuthShell>
</template>
