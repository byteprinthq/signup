import { http } from '@pterodactyl/sdk';
import { queryOptions } from '@tanstack/react-query';
import type { Field, Options } from '../api';

export interface FormInfo {
    way: Options['way'];
    names: boolean;
    domains: string[];
    fields: Field[];
    /** Pages of the extension Pages that have to be agreed to. */
    pages: { id: number; title: string; url: string; version: number }[];
    captcha: { kind: 'turnstile' | 'hcaptcha'; site: string } | null;
    password: string;
    language: string;
    words: Record<string, string>;
    ticket: string;
    at_least: number;
    /** When it arrived, by this browser's clock. */
    since: number;
}

/** null: the language of the page we stand on, which the panel or an extension for languages has set. Never the browser's: a page has one language. */
export const formQuery = (language: string | null) =>
    queryOptions({
        queryKey: ['signup', 'form', language],
        queryFn: async (): Promise<FormInfo> => ({ ...(await http.get<FormInfo>('/signup/form', { params: { language: language ?? document.documentElement.lang } })).data, since: Date.now() }),
        staleTime: 30 * 60_000,
        refetchOnWindowFocus: false,
    });

export const languages: Record<string, string> = { en: 'English', ar: 'العربية', de: 'Deutsch', fr: 'Français', es: 'Español', ru: 'Русский', 'zh-Hans': '简体中文' };

export type Say = (key: string, names?: Record<string, string | number>) => string;

export const sayer =
    (words: Record<string, string>): Say =>
    (key, names = {}) =>
        (words[key] ?? '').replace(/:([a-z_]+)/g, (all, name: string) => String(names[name] ?? all));
