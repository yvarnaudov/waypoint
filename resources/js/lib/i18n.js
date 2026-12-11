import { usePage } from '@inertiajs/vue3';

/** Translate an English UI string using the shared `translations` prop; `:name` placeholders are replaced. */
export function __(key, replacements = {}) {
    const translations = usePage().props.translations ?? {};
    let text = translations[key] ?? key;

    for (const [name, value] of Object.entries(replacements)) {
        text = text.replaceAll(`:${name}`, String(value));
    }

    return text;
}

/** Locale-prefixed URL: url('/login') -> '/bg/login'. */
export function url(path = '') {
    return `/${usePage().props.locale}${path}`;
}
