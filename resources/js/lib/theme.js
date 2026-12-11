import { ref } from 'vue';

const KEY = 'theme';

/** 'dark' | 'light'. Reads the stored choice, else the operating system's preference. */
export function preferredTheme() {
    try {
        const stored = localStorage.getItem(KEY);
        if (stored === 'dark' || stored === 'light') return stored;
    } catch {
        // storage can be blocked (private mode); fall through to the OS setting
    }

    return window.matchMedia?.('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
}

export const theme = ref(typeof window === 'undefined' ? 'dark' : preferredTheme());

export function applyTheme(value) {
    theme.value = value;
    document.documentElement.dataset.theme = value;
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', value === 'light' ? '#eef1f5' : '#0a0e12');
}

export function toggleTheme() {
    const next = theme.value === 'light' ? 'dark' : 'light';
    applyTheme(next);
    try {
        localStorage.setItem(KEY, next);
    } catch {
        // not persisted; still applied for this visit
    }
}
