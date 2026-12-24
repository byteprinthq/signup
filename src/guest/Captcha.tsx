import { useEffect, useRef } from 'react';
import type { FormInfo } from './form';

interface Service {
    render(at: HTMLElement, how: Record<string, unknown>): string;
    remove(id: string): void;
}

const scripts = { turnstile: 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=', hcaptcha: 'https://js.hcaptcha.com/1/api.js?render=explicit&onload=' };
const loading: Partial<Record<keyof typeof scripts, Promise<Service>>> = {};

/** Loaded only here, and only when the owner has entered keys: this is the one thing that is fetched from somebody else. */
const load = (kind: keyof typeof scripts) =>
    (loading[kind] ??= new Promise<Service>((done, failed) => {
        const all = window as unknown as Record<string, unknown>;
        const ready = `signupCaptcha_${kind}`;
        all[ready] = () => done(all[kind] as Service);
        const script = document.createElement('script');
        script.src = scripts[kind] + ready;
        script.async = true;
        script.onerror = () => {
            delete loading[kind];
            script.remove();
            failed(new Error(kind));
        };
        document.head.append(script);
    }));

/** The check of the chosen service. A new `key` asks again: each answer is good for one try. */
export default function Captcha({ info, onAnswer, onProblem }: { info: NonNullable<FormInfo['captcha']>; onAnswer: (answer: string) => void; onProblem: () => void }) {
    const box = useRef<HTMLDivElement>(null);
    const told = useRef({ onAnswer, onProblem });
    told.current = { onAnswer, onProblem };

    useEffect(() => {
        let gone = false;
        let clear = () => {};
        load(info.kind).then(
            (service) => {
                if (gone || !box.current) return;
                const id = service.render(box.current, {
                    sitekey: info.site,
                    theme: document.documentElement.classList.contains('light') ? 'light' : 'dark',
                    callback: (answer: string) => told.current.onAnswer(answer),
                    'expired-callback': () => told.current.onAnswer(''),
                    'error-callback': () => told.current.onProblem(),
                });
                clear = () => service.remove(id);
            },
            () => !gone && told.current.onProblem()
        );

        return () => {
            gone = true;
            clear();
        };
    }, [info.kind, info.site]);

    return <div ref={box} className='signup-captcha signup:min-h-16 signup:overflow-hidden' />;
}
