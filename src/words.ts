import { useExtensionTranslation } from './spoken';

/** The words of resources/lang/<language>/ui.php, from the build. Text for people never stands in the code. */
export function useWords() {
    const { t, locale, ready } = useExtensionTranslation('ui');

    // `ready`: a page of empty buttons helps nobody.
    // The panel itself may stay left to right. What we write does not.
    return { t, ready, locale, dir: locale.startsWith('ar') ? ('rtl' as const) : ('ltr' as const) };
}
