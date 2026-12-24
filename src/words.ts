import { http, useExtensionTranslation } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';

type Words = Record<string, string>;

/**
 * The words of resources/lang/<language>/ui.php. Text for people never stands in the code.
 *
 * For any language but English the panel asks its own route for two languages at once ("ar+en"), and that route refuses.
 * People would read the names of the words, so in that case they come from us.
 */
export function useWords() {
    const { t: panel, locale, ready } = useExtensionTranslation('ui');
    const missing = panel('title') === 'title';
    const { data } = useQuery({
        queryKey: ['signup', 'words', locale],
        queryFn: async () => (await http.get<{ words: Words }>(`/api/client/extensions/signup/words/${locale}`)).data.words,
        // Not before the panel has tried: until then nothing is said rather than the names of the words.
        enabled: ready && missing,
        // Until they are here the page waits. It never shows the names of the words.
        retry: true,
        retryDelay: 2500,
        staleTime: Infinity,
        gcTime: Infinity,
    });
    const own = (key: string, names: Record<string, string | number> = {}) => (data ? (data[key] ?? key) : '').replace(/:([a-z_]+)/g, (all, name: string) => String(names[name] ?? all));

    // `ready`: a page of empty buttons helps nobody.
    // The panel itself may stay left to right. What we write does not.
    return { t: missing ? own : panel, ready: !missing || !!data, locale, dir: locale.startsWith('ar') ? ('rtl' as const) : ('ltr' as const) };
}
