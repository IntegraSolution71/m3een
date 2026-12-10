import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

type Replacements = Record<string, string | number>;

/**
 * Translation in the Laravel style: the English text is the key, and
 * lang/<locale>.json holds the translation. Missing keys fall back to the
 * English text. ":name" placeholders are replaced from `replace`.
 */
export function translate(
    translations: Record<string, string> | undefined,
    key: string,
    replace: Replacements = {},
): string {
    let text = translations?.[key] ?? key;

    for (const [name, value] of Object.entries(replace)) {
        text = text.replaceAll(`:${name}`, String(value));
    }

    return text;
}

export function useTrans() {
    const { translations, locale, dir } = usePage().props;

    const t = useCallback(
        (key: string, replace?: Replacements) =>
            translate(translations, key, replace),
        [translations],
    );

    return { t, locale, dir, isRtl: dir === 'rtl' };
}
