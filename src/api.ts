import { http, httpErrorToHuman } from '@pterodactyl/sdk';
import { keepPreviousData, queryOptions, useQuery } from '@tanstack/react-query';

export interface Field {
    key: string;
    kind: 'text' | 'choice' | 'agree';
    label: string;
    help: string | null;
    required: boolean;
    options: string[];
    url: string | null;
}

export interface Options {
    way: 'open' | 'domains' | 'invite' | 'approval' | 'closed';
    domains: string[];
    blocked: string[];
    names: boolean;
    fields: Field[];
    welcome: string;
    tell: boolean;
    link_hours: number;
    keep_days: number;
    per_address: number;
    captcha: 'none' | 'turnstile' | 'hcaptcha';
    captcha_site: string;
    server: { on: boolean; egg: number | null; node: number | null; memory: number; disk: number; cpu: number; databases: number; backups: number; allocations: number; limit: number; name: string };
}

export interface Answer {
    key: string;
    kind: Field['kind'];
    label: string;
    value: string | true;
    url?: string | null;
}

export type State = 'new' | 'waiting' | 'joined' | 'refused';

export interface Person {
    id: number;
    state: State;
    username: string;
    email: string;
    name: string;
    language: string;
    answers: Answer[];
    invite: { code: string; note: string } | null;
    user: { id: number; username: string } | null;
    asked_at: string;
    confirmed_at: string | null;
    decided_at: string | null;
    decided_by: string | null;
    server: boolean;
    server_problem: string | null;
}

export interface Invite {
    id: number;
    code: string;
    link: string;
    note: string;
    uses: number | null;
    used: number;
    ends_at: string | null;
    open: boolean;
}

export interface Overview {
    way: Options['way'];
    link: string;
    joined: number;
    week: number;
    waiting: number;
    new: number;
    refused: number;
    invites: number;
    mail: boolean;
    server: { made: number; limit: number; problem: string | null } | null;
}

export interface Choices {
    options: Options;
    secret: boolean;
    eggs: { value: number; label: string }[];
    nodes: { value: number; label: string }[];
    blocked_start: string[];
}

export const base = '/api/admin/extensions/signup';
const get = async <T,>(path: string, params?: object): Promise<T> => (await http.get<T>(base + path, { params })).data;

export const overviewQuery = queryOptions({ queryKey: ['signup', 'overview'], queryFn: () => get<Overview>('') });
export const peopleQuery = (state: State, page: number, search: string) =>
    queryOptions({
        queryKey: ['signup', 'people', state, page, search],
        queryFn: () => get<{ people: Person[]; total: number; page: number; per_page: number }>('/people', { state, page, search: search || undefined }),
        placeholderData: keepPreviousData,
    });
export const invitesQuery = queryOptions({ queryKey: ['signup', 'invites'], queryFn: async () => (await get<{ invites: Invite[] }>('/invites')).invites });
export const optionsQuery = queryOptions({ queryKey: ['signup', 'options'], queryFn: () => get<Choices>('/options'), refetchOnWindowFocus: false });
export const userQuery = (user: string) => queryOptions({ queryKey: ['signup', 'user', user], queryFn: async () => (await get<{ person: Person | null }>(`/users/${user}`)).person });

/** How many people wait, for the menu of the administrators. */
export function useWaiting() {
    const { data } = useQuery({ queryKey: ['signup', 'overview', 'count'], queryFn: () => get<{ waiting: number }>('/count'), staleTime: 60_000, refetchInterval: 120_000 });

    return data?.waiting || null;
}

/** What is wrong, by field; '' holds what belongs to no field. */
export function problems(cause: unknown): Record<string, string> {
    const data = (cause as { response?: { data?: { errors?: { detail?: string; meta?: { source_field?: string } }[] } } })?.response?.data;
    const found: Record<string, string> = {};
    for (const { detail, meta } of data?.errors ?? []) if (detail && meta?.source_field) found[meta.source_field] ??= detail;

    return Object.keys(found).length ? found : { '': httpErrorToHuman(cause) };
}

/** The same in our own words: what the panel says about a field is English and names the field like a program does. */
export function fieldProblems(cause: unknown, t: (key: string) => string): Record<string, string> {
    const errors = (cause as { response?: { data?: { errors?: { detail?: string; meta?: { source_field?: string; rule?: string } }[] } } })?.response?.data?.errors ?? [];
    const found: Record<string, string> = {};
    for (const { detail, meta } of errors) if (meta?.source_field) found[meta.source_field] ??= t(meta.rule?.startsWith('required') ? 'needed' : meta.rule === 'unique' || detail?.startsWith('exists') ? 'exists' : 'unfit');

    return Object.keys(found).length ? found : problems(cause);
}
