import { ref } from 'vue';

const STORAGE_KEY = 'mbp_accent';

// Cores de destaque do painel. A primeira é a do template original.
export const ACCENTS = [
    { key: 'laranja', label: 'Laranja', color: '#f93a0b' },
    { key: 'dourado', label: 'Dourado', color: '#b8862f' },
    { key: 'vinho', label: 'Vinho', color: '#9b2c4a' },
    { key: 'roxo', label: 'Roxo', color: '#6610f2' },
    { key: 'azul', label: 'Azul', color: '#4885ed' },
    { key: 'verde', label: 'Verde', color: '#1ea97c' },
];

const accent = ref(document.documentElement.dataset.accent || 'laranja');

export function useAccent() {
    function setAccent(key) {
        accent.value = ACCENTS.some((a) => a.key === key) ? key : 'laranja';
        document.documentElement.dataset.accent = accent.value;

        try {
            localStorage.setItem(STORAGE_KEY, accent.value);
        } catch {
            // Navegação privada: a cor vale só nesta página.
        }
    }

    return { accent, setAccent };
}
