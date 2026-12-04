<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AuthShell from '../../components/auth/AuthShell.vue';

const page = usePage();
const tenant = computed(() => page.props.tenant);
const success = computed(() => page.props.flash?.success);
const initials = computed(() =>
    (tenant.value?.name ?? 'LUX')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0].toUpperCase())
        .join(''),
);

const showPassword = ref(false);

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
    <AuthShell title="Entrar">
        <form @submit.prevent="submit">
            <div class="lx-login__who">
                <span class="lx-login__seal" aria-hidden="true">{{ initials }}</span>
                <div>
                    <p class="lx-login__kicker">Painel</p>
                    <h1>{{ tenant?.name ?? 'Entrar' }}</h1>
                </div>
            </div>
            <p class="lx-login__lead">Que bom te ver de novo. Entre para ver sua agenda.</p>

            <p v-if="success" class="lx-login__status" role="status">{{ success }}</p>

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

            <div class="lx-login__field">
                <div class="lx-login__label-row">
                    <label for="password">Senha</label>
                    <Link href="/esqueci-a-senha" class="lx-login__forgot">Esqueci minha senha</Link>
                </div>
                <div class="lx-login__pass">
                    <input
                        id="password"
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        autocomplete="current-password"
                        required
                    />
                    <button
                        type="button"
                        class="lx-login__eye"
                        :aria-label="showPassword ? 'Esconder senha' : 'Mostrar senha'"
                        :aria-pressed="showPassword"
                        @click="showPassword = !showPassword"
                    >
                        <svg v-if="!showPassword" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z" /><circle cx="12" cy="12" r="3" /></svg>
                        <svg v-else viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 5.1A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.6 6.6C3.8 8.4 2 12 2 12s3.6 7 10 7a9.7 9.7 0 0 0 4.4-1M9.9 9.9a3 3 0 0 0 4.2 4.2" /></svg>
                    </button>
                </div>
            </div>

            <label class="lx-login__remember">
                <input v-model="form.remember" type="checkbox" />
                <span>Manter conectado neste aparelho</span>
            </label>

            <button type="submit" class="lx-login__submit" :disabled="form.processing">
                {{ form.processing ? 'Entrando…' : 'Entrar no painel' }}
                <span aria-hidden="true">→</span>
            </button>

            <p class="lx-login__foot">
                <a :href="tenant?.siteUrl ?? '/'">← Ver meu site</a>
            </p>
        </form>
    </AuthShell>
</template>
