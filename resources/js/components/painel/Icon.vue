<script setup>
/*
| Ícones de traço do painel (24×24, estilo do template). Cada nome é uma
| lista de caminhos SVG; desenhados com stroke="currentColor".
*/
const ICONS = {
    dashboard: ['M3 3h7v9H3z', 'M14 3h7v5h-7z', 'M14 12h7v9h-7z', 'M3 16h7v5H3z'],
    agenda: ['M3 5h18v16H3z', 'M3 10h18', 'M8 3v4', 'M16 3v4'],
    clientes: ['M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', 'M2 21v-1a7 7 0 0 1 14 0v1', 'M16 3.5a4 4 0 0 1 0 7.5', 'M22 21v-1a7 7 0 0 0-4-6.3'],
    servicos: ['M12 21c-4-3-8-6.5-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 4.5-4 8-8 11z'],
    horarios: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M12 7v5l3 2'],
    pagamentos: ['M2 6h20v12H2z', 'M2 10h20', 'M6 15h4'],
    relatorios: ['M4 20V10', 'M10 20V4', 'M16 20v-7', 'M22 20H2'],
    download: ['M12 4v11', 'M7 10l5 5 5-5', 'M4 20h16'],
    whatsapp: ['M3 21l1.6-4.7A8.5 8.5 0 1 1 7.7 19.4z', 'M9 9.5c0 3 2.5 5.5 5.5 5.5'],
    campanhas: ['M3 11v3a1 1 0 0 0 1 1h3l6 4V6L7 10H4a1 1 0 0 0-1 1z', 'M17 8a5 5 0 0 1 0 8', 'M19.5 5.5a8.5 8.5 0 0 1 0 13'],
    espera: ['M6 2h12', 'M6 22h12', 'M7 2v4a5 5 0 0 0 10 0V2', 'M7 22v-4a5 5 0 0 1 10 0v4'],
    site: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M3 12h18', 'M12 3c2.5 2.7 3.8 5.7 3.8 9s-1.3 6.3-3.8 9c-2.5-2.7-3.8-5.7-3.8-9S9.5 5.7 12 3z'],
    dominio: ['M5 11h14v10H5z', 'M8 11V7a4 4 0 0 1 8 0v4', 'M12 15v2'],
    bio: ['M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1', 'M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1'],
    packages: ['M3 7l9-4 9 4-9 4-9-4z', 'M3 7v10l9 4 9-4V7', 'M12 11v10'],
    vault: ['M4 4h16v16H4z', 'M4 15l4-4 4 4 3-3 5 5', 'M15 9h.01'],
    vip: ['M3 8l4 4 5-7 5 7 4-4-2 11H5z'],
    streaming: ['M3 6h13v12H3z', 'M16 10l5-3v10l-5-3'],
    directory: ['M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z', 'M12 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z'],
    assinatura: ['M6 3h12v18l-3-2-3 2-3-2-3 2z', 'M9 8h6', 'M9 12h6'],
    menu: ['M4 6h16', 'M4 12h10', 'M4 18h16'],
    search: ['M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14z', 'M20 20l-4-4'],
    plus: ['M12 5v14', 'M5 12h14'],
    moon: ['M20 14.5A8.5 8.5 0 1 1 9.5 4 7 7 0 0 0 20 14.5z'],
    sun: ['M12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10z', 'M12 1v2', 'M12 21v2', 'M4.2 4.2l1.4 1.4', 'M18.4 18.4l1.4 1.4', 'M1 12h2', 'M21 12h2', 'M4.2 19.8l1.4-1.4', 'M18.4 5.6l1.4-1.4'],
    bell: ['M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9z', 'M10 20a2 2 0 0 0 4 0'],
    palette: ['M12 21a9 9 0 1 1 9-9c0 2.5-2 3.5-3.5 3.5H15a2 2 0 0 0-1.5 3.3c.6.8.1 2.2-1.5 2.2z', 'M7.5 11h.01', 'M10 7h.01', 'M15 7.5h.01'],
    external: ['M14 4h6v6', 'M20 4l-9 9', 'M18 14v6H4V6h6'],
    logout: ['M15 4h4v16h-4', 'M10 17l5-5-5-5', 'M15 12H3'],
    chevron: ['M6 9l6 6 6-6'],
    seguranca: ['M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z', 'M9 12l2 2 4-4'],
    lock: ['M6 11h12v10H6z', 'M9 11V8a3 3 0 0 1 6 0v3'],
    close: ['M6 6l12 12', 'M18 6L6 18'],
    pin: ['M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z'],
    calendarCheck: ['M3 5h18v16H3z', 'M3 10h18', 'M8 3v4', 'M16 3v4', 'M9 15l2 2 4-4'],
};

defineProps({
    name: { type: String, required: true },
    size: { type: [Number, String], default: 20 },
});
</script>

<template>
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        class="shrink-0"
    >
        <path v-for="(d, i) in ICONS[name] ?? ICONS.dashboard" :key="i" :d="d" />
    </svg>
</template>
