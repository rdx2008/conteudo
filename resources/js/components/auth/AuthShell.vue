<script setup>
import { Head } from '@inertiajs/vue3';

/*
| Moldura das telas de acesso do painel (entrar, esqueci a senha, nova
| senha) no visual LUX: foto à esquerda no computador e cartão escuro com
| dourado. Não segue o tema claro/escuro do painel: a porta é sempre igual.
*/
defineProps({
    title: { type: String, required: true },
    photo: { type: String, default: '/plataforma/img/neon.webp' },
});
</script>

<template>
    <Head :title="title">
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Playfair+Display:ital,wght@0,600;1,500&display=swap" rel="stylesheet" />
        <meta name="theme-color" content="#0d0d0d" />
    </Head>

    <main class="lx-login">
        <aside class="lx-login__art" aria-hidden="true">
            <img :src="photo" alt="" width="933" height="1400" />
            <div class="lx-login__veil"></div>
            <div class="lx-login__quote">
                <img class="lx-login__logo" src="/plataforma/logo.png" alt="" width="128" height="40" />
                <p>Sua agenda, suas clientes e seus pagamentos <em>num só lugar.</em></p>
            </div>
        </aside>

        <section class="lx-login__side">
            <div class="lx-login__ring" aria-hidden="true"></div>
            <div class="lx-login__card">
                <img class="lx-login__logo lx-login__logo--top" src="/plataforma/logo.png" alt="LUX" width="128" height="40" />
                <slot />
            </div>
        </section>
    </main>
</template>

<style>
.lx-login {
    --gold: #c9a227;
    --gold-light: #e8d5a3;
    --ink: #0b0a0a;
    --text: #f4efe6;
    --muted: rgba(244, 239, 230, 0.66);
    --serif: 'Playfair Display', Georgia, serif;
    --sans: 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif;
    min-height: 100vh;
    min-height: 100dvh;
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    background: var(--ink);
    color: var(--text);
    font: 400 16px/1.6 var(--sans);
}
@media (min-width: 960px) {
    .lx-login { grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr); }
}

/* Foto (só no computador) */
.lx-login__art { position: relative; display: none; overflow: hidden; }
@media (min-width: 960px) { .lx-login__art { display: block; } }
.lx-login__art > img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; filter: saturate(0.9); }
.lx-login__veil { position: absolute; inset: 0; background: linear-gradient(180deg, rgba(11, 10, 10, 0.1) 30%, rgba(11, 10, 10, 0.88)), linear-gradient(90deg, transparent 70%, var(--ink)); }
.lx-login__quote { position: absolute; left: 48px; right: 64px; bottom: 56px; }
.lx-login__quote p { margin: 20px 0 0; max-width: 18ch; font: 600 clamp(1.8rem, 2.8vw, 2.6rem)/1.15 var(--serif); }
.lx-login__quote em { color: var(--gold); font-style: italic; font-weight: 500; }
.lx-login__logo { display: block; height: 40px; width: auto; }

/* Lado do formulário */
.lx-login__side { position: relative; display: grid; place-items: center; padding: 40px 20px; overflow: hidden;
    background: radial-gradient(60% 45% at 80% 10%, rgba(201, 162, 39, 0.16), transparent 70%), radial-gradient(50% 40% at 10% 100%, rgba(107, 15, 26, 0.4), transparent 70%); }
.lx-login__ring { position: absolute; width: min(120vw, 720px); aspect-ratio: 1; border-radius: 50%; border: 1px solid rgba(201, 162, 39, 0.16); pointer-events: none; }
.lx-login__ring::after { content: ''; position: absolute; inset: 14%; border-radius: 50%; border: 1px solid transparent; border-top-color: rgba(201, 162, 39, 0.5); animation: lx-spin 16s linear infinite; }
@keyframes lx-spin { to { rotate: 360deg; } }
@media (prefers-reduced-motion: reduce) { .lx-login__ring::after { animation: none; } }

.lx-login__card { position: relative; z-index: 1; width: 100%; max-width: 400px; padding: 36px 30px; border-radius: 22px;
    background: rgba(20, 18, 18, 0.72); border: 1px solid rgba(244, 239, 230, 0.1);
    box-shadow: 0 30px 80px -30px rgba(0, 0, 0, 0.8); backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px); }
.lx-login__logo--top { margin: 0 auto 28px; }
@media (min-width: 960px) { .lx-login__logo--top { display: none; } }

.lx-login__who { display: flex; align-items: center; gap: 14px; }
.lx-login__seal { flex: none; display: grid; place-items: center; width: 52px; height: 52px; border-radius: 50%; border: 1px solid var(--gold); color: var(--gold); font: italic 500 1.15rem/1 var(--serif); }
.lx-login__kicker { margin: 0; font: 600 0.7rem/1 var(--sans); letter-spacing: 0.28em; text-transform: uppercase; color: var(--gold); }
.lx-login__who h1 { margin: 6px 0 0; font: 600 1.7rem/1.15 var(--serif); }
.lx-login__lead { margin: 14px 0 26px; color: var(--muted); font-size: 0.95rem; }

.lx-login__field { margin-bottom: 18px; }
.lx-login__field label { display: block; margin-bottom: 6px; font-size: 0.85rem; font-weight: 500; }
.lx-login__field input, .lx-login__pass input { width: 100%; min-height: 50px; padding: 0 16px; border-radius: 12px; border: 1px solid rgba(244, 239, 230, 0.16);
    background: rgba(255, 255, 255, 0.04); color: var(--text); font: 400 1rem/1 var(--sans); outline: none; transition: border-color 0.2s, background 0.2s, box-shadow 0.2s; }
.lx-login__field input:focus { border-color: var(--gold); background: rgba(255, 255, 255, 0.06); box-shadow: 0 0 0 4px rgba(201, 162, 39, 0.15); }
.lx-login__field input[aria-invalid='true'] { border-color: #e0707c; }
.lx-login__pass { position: relative; }
.lx-login__pass input { padding-right: 52px; }
.lx-login__eye { position: absolute; top: 50%; right: 6px; translate: 0 -50%; display: grid; place-items: center; width: 40px; height: 40px; border: 0; border-radius: 10px; background: transparent; color: var(--muted); cursor: pointer; }
.lx-login__eye:hover { color: var(--gold); }
.lx-login__error { margin: 6px 0 0; font-size: 0.85rem; color: #f09aa3; }

.lx-login__remember { display: flex; align-items: center; gap: 10px; margin: 4px 0 24px; font-size: 0.9rem; color: var(--muted); cursor: pointer; }
.lx-login__remember input { width: 18px; height: 18px; accent-color: var(--gold); }

.lx-login__submit { display: flex; width: 100%; min-height: 52px; align-items: center; justify-content: center; gap: 10px; border: 0; border-radius: 999px;
    background: linear-gradient(135deg, var(--gold-light), var(--gold) 45%, #a8841e); color: #0d0d0d; font: 600 1rem/1 var(--sans); cursor: pointer;
    box-shadow: 0 14px 34px -14px var(--gold); transition: transform 0.2s, box-shadow 0.2s; }
.lx-login__submit:hover { transform: translateY(-2px); box-shadow: 0 18px 40px -14px var(--gold); }
.lx-login__submit:disabled { opacity: 0.6; transform: none; cursor: wait; }

.lx-login__foot { margin: 22px 0 0; text-align: center; font-size: 0.85rem; }
.lx-login__foot a { color: var(--muted); text-decoration: none; }
.lx-login__foot a:hover { color: var(--gold); }

.lx-login :focus-visible { outline: 3px solid var(--gold); outline-offset: 3px; }

.lx-login__status { margin: 0 0 20px; padding: 12px 14px; border-radius: 12px; border: 1px solid rgba(201, 162, 39, 0.4); background: rgba(201, 162, 39, 0.1); font-size: 0.9rem; }
.lx-login__links { display: flex; justify-content: space-between; gap: 12px; margin: 22px 0 0; font-size: 0.85rem; }
.lx-login__links a, .lx-login__forgot { color: var(--muted); text-decoration: none; }
.lx-login__links a:hover, .lx-login__forgot:hover { color: var(--gold); }
.lx-login__label-row { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; }
.lx-login__forgot { font-size: 0.8rem; }
.lx-login__hint { margin: 6px 0 0; font-size: 0.8rem; color: var(--muted); }
.lx-login__title { margin: 8px 0 0; font: 600 1.8rem/1.15 var(--serif); }
.lx-login__lead strong { color: var(--text); font-weight: 600; word-break: break-all; }
.lx-login__meter { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; margin-top: 10px; }
.lx-login__meter span { height: 4px; border-radius: 4px; background: rgba(244, 239, 230, 0.12); transition: background 0.3s; }
.lx-login__meter span.is-on { background: var(--gold); }
</style>
