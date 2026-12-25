import { useEffect, useState, type ReactNode } from 'react';
import { Button, Card, http, Input, NumberInput, Select, Switch, TextArea, toast, useNavigationBlocker } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { base, optionsQuery, fieldProblems, type Choices, type Options } from '../api';
import Fields from './Fields';
import { Pending, Row } from './parts';
import { useWords } from '../words';
import { sure } from '../step';

const ways = ['approval', 'invite', 'domains', 'open', 'closed'] as const;

export default function Settings(props: { dirty: boolean; onDirty: (dirty: boolean) => void }) {
    const { data, error, refetch } = useQuery(optionsQuery);

    return data ? <Form choices={data} {...props} /> : <Pending error={error} again={() => void refetch()} />;
}

const lines = (text: string) =>
    text
        .split(/[\s,;]+/)
        .map((one) => one.trim())
        .filter(Boolean);

function Form({ choices, dirty, onDirty }: { choices: Choices; dirty: boolean; onDirty: (dirty: boolean) => void }) {
    const { t } = useWords();
    const client = useQueryClient();
    const [now, setNow] = useState<Options>(choices.options);
    // Kept as typed: a half written domain must not jump.
    const [domains, setDomains] = useState(choices.options.domains.join('\n'));
    const [blocked, setBlocked] = useState(choices.options.blocked.join('\n'));
    const [secret, setSecret] = useState('');
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    // The first thing that does not fit may be far above the button, or under it.
    useEffect(() => {
        if (Object.keys(wrong).length) document.querySelector('.signup-settings .signup-wrong')?.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    }, [wrong]);
    useNavigationBlocker(dirty, { confirm: sure(t('leave')) });

    const set = (more: Partial<Options>) => {
        setNow((old) => ({ ...old, ...more }));
        onDirty(true);
    };
    const setServer = (more: Partial<Options['server']>) => set({ server: { ...now.server, ...more } });
    const save = async () => {
        setBusy(true);
        try {
            const { data } = await http.put<Choices>(`${base}/options`, { ...now, domains: lines(domains), blocked: lines(blocked), captcha_secret: secret || null });
            client.setQueryData(optionsQuery.queryKey, data);
            setNow(data.options);
            setDomains(data.options.domains.join('\n'));
            setBlocked(data.options.blocked.join('\n'));
            setSecret('');
            setWrong({});
            onDirty(false);
            toast.success(t('saved'));
            void client.invalidateQueries({ queryKey: ['signup', 'overview'] });
            void client.invalidateQueries({ queryKey: ['signup', 'form'] });
        } catch (cause) {
            const found = fieldProblems(cause, t);
            setWrong(found);
            toast.error(found[''] ?? t('look_again'));
        } finally {
            setBusy(false);
        }
    };
    /** The message of a list belongs to one of its lines: "blocked.3". */
    const wrongIn = (list: string) => wrong[list] ?? Object.entries(wrong).find(([key]) => key.startsWith(`${list}.`))?.[1];
    const number = (key: 'link_hours' | 'keep_days' | 'per_address', min: number, max: number) => (
        <Row id={`signup-${key}`} label={t(`set.${key}`)} help={t(`set.${key}_help`)} error={wrong[key]}>
            <NumberInput id={`signup-${key}`} value={now[key]} min={min} max={max} onValueChange={(value) => set({ [key]: value ?? min })} />
        </Row>
    );
    const size = (key: 'memory' | 'disk' | 'cpu' | 'databases' | 'backups' | 'allocations' | 'limit', min: number) => (
        <Row id={`signup-server-${key}`} label={t(`server.${key}`)} error={wrong[`server.${key}`]}>
            <NumberInput id={`signup-server-${key}`} value={now.server[key]} min={min} onValueChange={(value) => setServer({ [key]: value ?? min })} />
        </Row>
    );

    return (
        <div className='signup-settings signup:space-y-6'>
            <Card title={t('set.way')}>
                <div role='radiogroup' aria-label={t('set.way')} className='signup-ways signup:grid signup:gap-3 signup:md:grid-cols-2'>
                    {ways.map((way) => (
                        <label key={way} data-selected={now.way === way || undefined} className={`signup-choice signup:flex signup:min-h-10 signup:cursor-pointer signup:flex-col signup:gap-1 signup:rounded-lg signup:border signup:p-4 signup:transition-colors signup:duration-150 signup:has-focus-visible:ring-2 signup:has-focus-visible:ring-ring ${now.way === way ? 'signup:border-primary' : 'signup:border-border signup:hover:border-muted-foreground'}`}>
                            <input type='radio' name='signup-way' value={way} checked={now.way === way} onChange={() => set({ way })} className='signup:sr-only' />
                            <span className='signup:font-medium'>{t(`way.${way}`)}</span>
                            <span className='signup:text-sm signup:text-muted-foreground'>{t(`way.${way}_text`)}</span>
                        </label>
                    ))}
                </div>
                <div className='signup:mt-5 signup:space-y-5'>
                    {now.way === 'domains' && (
                        <Row id='signup-domains' label={t('set.domains')} help={t('set.domains_help')} error={wrongIn('domains')}>
                            <TextArea
                                id='signup-domains'
                                dir='ltr'
                                rows={3}
                                value={domains}
                                placeholder='example.com'
                                onChange={(event) => {
                                    setDomains(event.target.value);
                                    onDirty(true);
                                }}
                            />
                        </Row>
                    )}
                    {now.way === 'approval' && <Switch checked={now.tell} onChange={(tell) => set({ tell })} label={t('set.tell')} description={t('set.tell_help')} controlPosition='end' />}
                </div>
            </Card>

            <Card title={t('set.asked')}>
                <div className='signup:space-y-5'>
                    <p className='signup:text-sm signup:text-muted-foreground'>{t('set.asked_help')}</p>
                    <Switch checked={now.names} onChange={(names) => set({ names })} label={t('set.names')} description={t('set.names_help')} controlPosition='end' />
                    <Fields fields={now.fields} wrong={wrong} onChange={(fields) => set({ fields })} />
                </div>
            </Card>

            <Card title={t('set.after')}>
                <div className='signup:space-y-5'>
                    <Row id='signup-welcome' label={t('set.welcome')} help={t('set.welcome_help')} error={wrong.welcome}>
                        <TextArea id='signup-welcome' rows={4} maxLength={3000} value={now.welcome} onChange={(event) => set({ welcome: event.target.value })} />
                    </Row>
                    <Switch checked={now.server.on} onChange={(on) => setServer({ on })} label={t('server.on')} description={t('server.on_help')} controlPosition='end' />
                    {now.server.on && (
                        <div className='signup-server signup-in signup:space-y-4'>
                            <div className='signup:grid signup:gap-4 signup:md:grid-cols-2'>
                                <Row id='signup-egg' label={t('server.egg')} error={wrong['server.egg']}>
                                    <Select id='signup-egg' value={now.server.egg} placeholder={t('choose')} options={choices.eggs} onChange={(egg) => setServer({ egg: Number(egg) })} />
                                </Row>
                                <Row id='signup-node' label={t('server.node')} error={wrong['server.node']}>
                                    <Select id='signup-node' value={now.server.node ?? 0} options={[{ value: 0, label: t('server.any') }, ...choices.nodes]} onChange={(node) => setServer({ node: Number(node) || null })} />
                                </Row>
                                <Row id='signup-server-name' label={t('server.name')} help={t('server.name_help', { name: ':name' })} error={wrong['server.name']}>
                                    <Input id='signup-server-name' maxLength={80} value={now.server.name} onChange={(event) => setServer({ name: event.target.value })} />
                                </Row>
                                {size('limit', 1)}
                            </div>
                            <div className='signup:grid signup:grid-cols-2 signup:gap-4 signup:md:grid-cols-3'>
                                {size('memory', 64)}
                                {size('disk', 64)}
                                {size('cpu', 1)}
                                {size('databases', 0)}
                                {size('backups', 0)}
                                {size('allocations', 0)}
                            </div>
                        </div>
                    )}
                </div>
            </Card>

            <Card title={t('set.safety')}>
                <div className='signup:space-y-5'>
                    <div className='signup:grid signup:gap-4 signup:md:grid-cols-3'>
                        {number('per_address', 1, 1000)}
                        {number('link_hours', 1, 168)}
                        {number('keep_days', 1, 60)}
                    </div>
                    <Row id='signup-blocked' label={t('set.blocked')} help={t('set.blocked_help')} error={wrongIn('blocked')}>
                        <TextArea
                            id='signup-blocked'
                            dir='ltr'
                            rows={5}
                            value={blocked}
                            onChange={(event) => {
                                setBlocked(event.target.value);
                                onDirty(true);
                            }}
                        />
                    </Row>
                    <Row id='signup-captcha' label={t('set.captcha')} help={t('set.captcha_help')} error={wrong.captcha}>
                        <Select
                            id='signup-captcha'
                            value={now.captcha}
                            options={[
                                { value: 'none', label: t('set.captcha_none') },
                                { value: 'turnstile', label: 'Cloudflare Turnstile' },
                                { value: 'hcaptcha', label: 'hCaptcha' },
                            ]}
                            onChange={(captcha) => set({ captcha: captcha as Options['captcha'] })}
                        />
                    </Row>
                    {now.captcha !== 'none' && (
                        <div className='signup-in signup:grid signup:gap-4 signup:md:grid-cols-2'>
                            <Row id='signup-site' label={t('set.captcha_site')} error={wrong.captcha_site}>
                                <Input id='signup-site' dir='ltr' autoComplete='off' value={now.captcha_site} onChange={(event) => set({ captcha_site: event.target.value.trim() })} />
                            </Row>
                            <Row id='signup-secret' label={t('set.captcha_secret')} help={choices.secret ? t('set.captcha_kept') : undefined} error={wrong.captcha_secret}>
                                <Input
                                    id='signup-secret'
                                    type='password'
                                    dir='ltr'
                                    autoComplete='new-password'
                                    placeholder={choices.secret ? '********' : undefined}
                                    value={secret}
                                    onChange={(event) => {
                                        setSecret(event.target.value.trim());
                                        onDirty(true);
                                    }}
                                />
                            </Row>
                        </div>
                    )}
                </div>
            </Card>
            <SaveBar shown={dirty}>
                <Button
                    isSecondary
                    disabled={busy}
                    onClick={() => {
                        setNow(choices.options);
                        setDomains(choices.options.domains.join('\n'));
                        setBlocked(choices.options.blocked.join('\n'));
                        setSecret('');
                        setWrong({});
                        onDirty(false);
                    }}
                >
                    {t('undo')}
                </Button>
                <Button isLoading={busy} onClick={() => void save()} className='signup-save'>
                    {t('save')}
                </Button>
            </SaveBar>
        </div>
    );
}

/** Stays in sight while there is something to save. */
function SaveBar({ shown, children }: { shown: boolean; children: ReactNode }) {
    const { t } = useWords();

    return shown ? (
        <div className='signup-savebar signup-in signup:sticky signup:bottom-4 signup:z-10 signup:flex signup:flex-wrap signup:items-center signup:justify-end signup:gap-3 signup:rounded-lg signup:border signup:border-border signup:bg-popover signup:p-3 signup:text-popover-foreground signup:shadow-lg'>
            <p className='signup:me-auto signup:w-full signup:text-sm signup:sm:w-auto'>{t('unsaved')}</p>
            {children}
        </div>
    ) : null;
}
