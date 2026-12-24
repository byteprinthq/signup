import { useSyncExternalStore } from 'react';

/** Where somebody is: the part of the address behind #. It works with the back button and needs no page of its own. */
export type Place = { kind: 'form'; code: string } | { kind: 'confirm'; uuid: string; token: string };

const read = (hash: string): Place | null => {
    const [name, what, first = '', second = ''] = hash.replace(/^#/, '').split('/');
    if (name !== 'signup') return null;
    if (what === 'confirm') return { kind: 'confirm', uuid: first, token: second };
    let code = '';
    try {
        code = what === 'invite' ? decodeURIComponent(first).slice(0, 40) : '';
    } catch {}

    return { kind: 'form', code };
};

const listen = (changed: () => void) => {
    addEventListener('hashchange', changed);
    addEventListener('popstate', changed);

    return () => {
        removeEventListener('hashchange', changed);
        removeEventListener('popstate', changed);
    };
};

export function usePlace(): Place | null {
    const hash = useSyncExternalStore(listen, () => location.hash);

    return read(hash);
}
