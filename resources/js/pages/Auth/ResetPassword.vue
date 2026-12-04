<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AuthShell from '../../components/auth/AuthShell.vue';

const props = defineProps({
    token: { type: String, required: true },
    email: { type: String, default: '' },
});

const show = ref(false);
const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

// Medidor simples: tamanho, número e letra maiúscula.
const strength = computed(() => {
    const p = form.password;
    return [p.length >= 8, p.length >= 12, /\d/.test(p), /[A-Z]/.test(p) && /[a-z]/.test(p)].filter(Boolean).length;
});
const strengthLabel = computed(() => ['Muito curta', 'Fraca', 'Razoável', 'Boa', 'Forte'][strength.value]);

function submit() {
    form.post('/nova-senha', { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <AuthShell title="Nova senha">
        <form @submit.prevent="submit">
            <p class="lx-login__kicker">Painel</p>
            <h1 class="lx-login__title">Crie sua nova senha</h1>
            <p class="lx-login__lead">Para <strong>{{ form.email }}</strong>. Use pelo menos 8 caracteres.</p>

            <p v-if="form.errors.email" class="lx-login__error lx-login__status" role="alert">
                {{ form.errors.email }}
                <Link href="/esqueci-a-senha" class="lx-login__forgot">Pedir novo link</Link>
            </p>

            <div class="lx-login__field">
                <label for="password">Nova senha</label>
                <div class="lx-login__pass">
                    <input
                        id="password"
                        v-model="form.password"
                        :type="show ? 'text' : 'password'"
                        autocomplete="new-password"
                        minlength="8"
                        required
                        autofocus
                        :aria-invalid="!!form.errors.password"
                        aria-describedby="password-hint"
                    />
                    <button type="button" class="lx-login__eye" :aria-label="show ? 'Esconder senha' : 'Mostrar senha'" :aria-pressed="show" @click="show = !show">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z" /><circle cx="12" cy="12" r="3" /></svg>
                    </button>
                </div>
                <div class="lx-login__meter" aria-hidden="true">
                    <span v-for="i in 4" :key="i" :class="{ 'is-on': strength >= i }"></span>
                </div>
                <p id="password-hint" class="lx-login__hint">{{ form.password ? strengthLabel : 'Dica: misture letras, números e maiúsculas.' }}</p>
                <p v-if="form.errors.password" class="lx-login__error" role="alert">{{ form.errors.password }}</p>
            </div>

            <div class="lx-login__field">
                <label for="password_confirmation">Repita a nova senha</label>
                <input id="password_confirmation" v-model="form.password_confirmation" :type="show ? 'text' : 'password'" autocomplete="new-password" required />
            </div>

            <button type="submit" class="lx-login__submit" :disabled="form.processing">
                {{ form.processing ? 'Salvando…' : 'Salvar nova senha' }}
                <span aria-hidden="true">→</span>
            </button>
        </form>
    </AuthShell>
</template>
