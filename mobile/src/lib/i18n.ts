// Same keys and files as the web: the key is the English sentence, living in
// the owning module's lang/{en,pt,es}.json or in the root lang/.
const files = import.meta.glob<Record<string, string>>(
    ['../../../lang/*.json', '../../../Modules/*/lang/*.json'],
    { eager: true, import: 'default' },
);

const supported = ['en', 'pt', 'es'];

function detectLocale(): string {
    const stored = localStorage.getItem('locale');
    const preferred = stored ?? navigator.language.slice(0, 2);

    return supported.includes(preferred) ? preferred : 'en';
}

export const locale = detectLocale();

const translations: Record<string, string> = {};

for (const [path, content] of Object.entries(files)) {
    if (path.endsWith(`/${locale}.json`)) {
        Object.assign(translations, content);
    }
}

export function __(key: string, replace: Record<string, string | number> = {}): string {
    let text = translations[key] ?? key;

    for (const [name, value] of Object.entries(replace)) {
        text = text.replaceAll(`:${name}`, String(value));
    }

    return text;
}
