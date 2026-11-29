import { ref } from 'vue';

const STORAGE_KEY = 'mbp_theme';
const theme = ref(document.documentElement.dataset.theme === 'light' ? 'light' : 'dark');

export function useTheme() {
    function setTheme(value) {
        theme.value = value === 'light' ? 'light' : 'dark';
        document.documentElement.dataset.theme = theme.value;

        try {
            localStorage.setItem(STORAGE_KEY, theme.value);
        } catch {
            // Navegação privada pode bloquear o localStorage. O tema vale só nesta página.
        }
    }

    function toggleTheme() {
        setTheme(theme.value === 'light' ? 'dark' : 'light');
    }

    return { theme, setTheme, toggleTheme };
}
