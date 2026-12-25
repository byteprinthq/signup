import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Button, Card, Checkbox, http, httpErrorToHuman, Input, Label, PasswordInput, Portal, Select, Spinner } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { problems } from '../api';
import Captcha from './Captcha';
import { formQuery, languages, sayer, type FormInfo, type Say } from './form';
import type { Place } from './place';

type Wrong = Record<string, string>;

/** Without an answer there is nothing to read, and the panel's own sentence about it is English. */
const whatIsWrong = (cause: unknown, say: Say): Wrong => ((cause as { response?: unknown }).response ? problems(cause) : { '': say('no_answer') });

/** The extension Languages has its own choice in the same corner of every sign-in page. Two of them would be one too many. */
const chosenElsewhere = () => 'langs' in window;

/** Everything somebody without an account sees. */
export default function Join({ place }: { place: Place }) {
    const [language, setLanguage] = useState<string | null>(null);
    const { data: info, error, refetch } = useQuery({ ...formQuery(language), placeholderData: keepPreviousData });

    if (!info) {
        return (
            <Frame>
                {error ? (
                    <div className='signup-problem signup:space-y-4'>
                        <p>{httpErrorToHuman(error)}</p>
                        <Button onClick={() => void refetch()}>Try again</Button>
                    </div>
                ) : (
                    <Spinner centered />
                )}
            </Frame>
        );
    }
    const say = sayer(info.words);

    return (
        <Frame language={info.language}>
            {place.kind === 'confirm' ? <Confirm key={place.uuid} place={place} info={info} say={say} /> : <Ask code={place.code} info={info} say={say} fresh={async () => (await refetch()).data ?? info} />}
            <div className='signup-foot signup:mt-6 signup:flex signup:flex-wrap signup:items-center signup:justify-between signup:gap-x-4 signup:gap-y-2 signup:border-t signup:border-border signup:pt-4 signup:text-sm'>
                <a href='#signin' className='signup-back signup:py-2.5 signup:text-muted-foreground signup:underline-offset-4 signup:transition-colors signup:hover:text-foreground signup:hover:underline'>
                    {say('to_signin')}
                </a>
            </div>
            {!chosenElsewhere() && (
                <Portal>
                    <div className='signup-language'>
                        <label htmlFor='signup-language' className='signup:sr-only'>
                            {say('language')}
                        </label>
                        <Select id='signup-language' value={language ?? info.language} options={Object.entries(languages).map(([value, label]) => ({ value, label }))} onChange={(value) => setLanguage(String(value))} />
                    </div>
                </Portal>
            )}
        </Frame>
    );
}

function Frame({ language, children }: { language?: string; children: ReactNode }) {
    return (
        <Card className='signup-box signup-in signup:mx-auto signup:w-full signup:max-w-md signup:p-6'>
            <div lang={language} dir={language === 'ar' ? 'rtl' : 'ltr'}>
                {children}
            </div>
        </Card>
    );
}

/** A form is good for one request and for some hours. After that the page gets itself another one. */
const tooOld = 5 * 3600_000;

function Ask({ code, info, say, fresh }: { code: string; info: FormInfo; say: Say; fresh: () => Promise<FormInfo> }) {
    const [values, setValues] = useState<Record<string, string>>({ code });
    const [answers, setAnswers] = useState<Record<string, string | boolean>>({});
    // By page and version: a page that changed is unticked again.
    const [ticked, setTicked] = useState<string[]>([]);
    const [wrong, setWrong] = useState<Wrong>({});
    const [captcha, setCaptcha] = useState({ answer: '', round: 0 });
    const [busy, setBusy] = useState(false);
    const [codeOpen, setCodeOpen] = useState(false);
    const [sent, setSent] = useState<{ email: string; until: number } | null>(null);
    const form = useRef<HTMLFormElement>(null);

    useEffect(() => {
        if (code) setValues((now) => ({ ...now, code }));
    }, [code]);
    // Whoever cannot see the message lands on the field it is about.
    useEffect(() => {
        if (Object.keys(wrong).length) form.current?.querySelector<HTMLElement>('[aria-invalid="true"], .signup-wrong')?.focus();
    }, [wrong]);

    if (info.way === 'closed') return <Message title={say('title')} text={say('closed')} />;
    if (sent) return <Sent {...sent} say={say} language={info.language} back={() => setSent(null)} />;

    const set = (name: string) => (value: string) => setValues((now) => ({ ...now, [name]: value }));
    const send = async (event: FormEvent) => {
        event.preventDefault();
        if (busy) return;
        setBusy(true);
        try {
            const { ticket, since, at_least } = Date.now() - info.since > tooOld ? await fresh() : info;
            // Who has everything filled in by the browser is faster than the form allows. The page waits, not the person.
            await new Promise((done) => setTimeout(done, Math.max(0, since + at_least * 1000 + 500 - Date.now())));
            const { data } = await http.post<{ wait: number }>('/signup/ask', { ...values, answers, agreed: info.pages.filter((page) => ticked.includes(`${page.id}.${page.version}`)).map(({ id, version }) => ({ id, version })), captcha: captcha.answer, ticket, language: info.language });
            setWrong({});
            void fresh();
            setSent({ email: values.email ?? '', until: Date.now() + data.wait * 1000 });
        } catch (cause) {
            const found = whatIsWrong(cause, say);
            setWrong(found);
            // A page changed or came new meanwhile: show what is there now.
            if (Object.keys(found).some((name) => name.startsWith('agreed.'))) void fresh();
            setCaptcha(({ round }) => ({ answer: '', round: round + 1 }));
        } finally {
            setBusy(false);
        }
    };
    const field = (name: string, more: Partial<Parameters<typeof Text>[0]> = {}) => <Text name={name} label={say(name)} value={values[name] ?? ''} onChange={set(name)} error={wrong[name]} {...more} />;
    // An invite opens every door, so there is always a place for one. It stands in front only when nobody gets in without.
    const needsCode = info.way === 'invite';
    const showsCode = needsCode || codeOpen || !!code || !!wrong.code;
    const loose = wrong[''] ?? wrong.form ?? wrong.captcha;

    return (
        <form ref={form} onSubmit={(event) => void send(event)} noValidate className='signup-form signup:space-y-4'>
            <header className='signup:space-y-1'>
                <h1 className='signup-title signup:text-xl signup:font-semibold signup:text-foreground'>{say('title')}</h1>
                <p className='signup-about signup:text-sm signup:text-muted-foreground'>{say(`about_${info.way}`, { domains: info.domains.join(', ') })}</p>
            </header>
            {showsCode && field('code', { autoComplete: 'off', dir: 'ltr' })}
            {field('username', { autoComplete: 'username', dir: 'ltr', autoCapitalize: 'none' })}
            {field('email', { type: 'email', autoComplete: 'email', dir: 'ltr' })}
            {info.names && (
                <div className='signup:grid signup:gap-4 signup:sm:grid-cols-2'>
                    {field('name_first', { autoComplete: 'given-name' })}
                    {field('name_last', { autoComplete: 'family-name' })}
                </div>
            )}
            {field('password', { type: 'password', autoComplete: 'new-password', help: info.password, dir: 'ltr' })}
            {info.fields.map((one) => {
                const error = wrong[`answers.${one.key}`];
                const id = `signup-${one.key}`;
                const change = (value: string | boolean) => setAnswers((now) => ({ ...now, [one.key]: value }));
                const label = one.required || one.kind === 'agree' ? one.label : `${one.label} (${say('optional')})`;
                // The owner writes in one language, the page may be in another. That keeps the signs of each in place.
                const title = (
                    <>
                        <bdi>{one.label}</bdi>
                        {label === one.label ? '' : ` (${say('optional')})`}
                    </>
                );

                return one.kind === 'text' ? (
                    <Text key={one.key} name={one.key} label={label} value={String(answers[one.key] ?? '')} onChange={change} error={error} help={one.help ?? undefined} maxLength={500} />
                ) : one.kind === 'choice' ? (
                    <div key={one.key} className='signup-field signup:space-y-1.5'>
                        <Label isLight htmlFor={id}>
                            {title}
                        </Label>
                        <Select id={id} value={(answers[one.key] as string) ?? null} placeholder={say('choose')} hasError={!!error} aria-invalid={!!error || undefined} aria-describedby={`${id}-help`} options={one.options.map((value) => ({ value, label: value }))} onChange={(value) => change(String(value))} />
                        <Help id={`${id}-help`} error={error} help={one.help} />
                    </div>
                ) : (
                    <div key={one.key} className='signup-field signup-agree signup:space-y-1.5'>
                        <div className='signup:flex signup:items-start signup:gap-3 signup:py-1.5'>
                            <Checkbox id={id} checked={answers[one.key] === true} onChange={change} aria-invalid={!!error || undefined} aria-describedby={`${id}-help`} className='signup:mt-0.5 signup:shrink-0' />
                            <div className='signup:min-w-0 signup:text-sm signup:wrap-anywhere'>
                                <label htmlFor={id}>{title}</label>{' '}
                                {one.url && (
                                    <a href={one.url} target='_blank' rel='noopener noreferrer' className='signup-tap signup:text-foreground signup:underline signup:underline-offset-4'>
                                        {say('read')}
                                    </a>
                                )}
                            </div>
                        </div>
                        <Help id={`${id}-help`} error={error} help={one.help} />
                    </div>
                );
            })}
            {info.pages.map((page) => {
                const error = wrong[`agreed.${page.id}`];
                const id = `signup-page-${page.id}`;
                const seen = `${page.id}.${page.version}`;

                return (
                    <div key={seen} className='signup-field signup-agree signup:space-y-1.5'>
                        <div className='signup:flex signup:items-start signup:gap-3 signup:py-1.5'>
                            <Checkbox id={id} checked={ticked.includes(seen)} onChange={(on) => setTicked((now) => (on ? [...now, seen] : now.filter((one) => one !== seen)))} aria-invalid={!!error || undefined} aria-describedby={`${id}-help`} className='signup:mt-0.5 signup:shrink-0' />
                            <div className='signup:min-w-0 signup:text-sm signup:wrap-anywhere'>
                                <label htmlFor={id}>{say('agree_page', { title: page.title })}</label>{' '}
                                <a href={page.url} target='_blank' rel='noopener noreferrer' className='signup-tap signup:text-foreground signup:underline signup:underline-offset-4'>
                                    {say('read')}
                                </a>
                            </div>
                        </div>
                        <Help id={`${id}-help`} error={error} />
                    </div>
                );
            })}
            <div inert className='signup-more'>
                <input name='website' autoComplete='off' value={values.website ?? ''} onChange={(event) => set('website')(event.target.value)} />
            </div>
            {info.captcha && <Captcha key={captcha.round} info={info.captcha} onAnswer={(answer) => setCaptcha((now) => ({ ...now, answer }))} onProblem={() => setWrong({ captcha: say('captcha_missing') })} />}
            {loose && <Loose>{loose}</Loose>}
            <Button type='submit' size='xlarge' isLoading={busy} disabled={busy || (!!info.captcha && !captcha.answer)} className='signup-send signup:w-full'>
                {say(info.way === 'approval' && !values.code ? 'send_approval' : 'send')}
            </Button>
            {!showsCode && (
                <button type='button' onClick={() => setCodeOpen(true)} className='signup-has-code signup:block signup:min-h-10 signup:cursor-pointer signup:text-sm signup:text-muted-foreground signup:underline-offset-4 signup:transition-colors signup:hover:text-foreground signup:hover:underline'>
                    {say('have_code')}
                </button>
            )}
        </form>
    );
}

/** The letter is on its way. The same words for everybody, whether the address is known or not. */
function Sent({ email, until, say, language, back, link }: { email: string; until: number; say: Say; language: string; back?: () => void; link?: { uuid: string; token: string } }) {
    const [next, setNext] = useState(until);
    const [now, setNow] = useState(Date.now);
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const left = Math.max(0, Math.ceil((next - now) / 1000));

    useEffect(() => {
        const clock = setInterval(() => setNow(Date.now()), 1000);

        return () => clearInterval(clock);
    }, []);
    const again = async () => {
        setBusy(true);
        try {
            const { data } = await http.post<{ wait: number }>('/signup/again', { ...link, language });
            setNow(Date.now());
            setNext(Date.now() + data.wait * 1000);
            setNote(say('sent_again'));
        } catch (cause) {
            setNote(whatIsWrong(cause, say)[''] ?? httpErrorToHuman(cause));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Message title={say('sent')} text={email ? say('sent_to', { email }) : say('sent_text')}>
            <p className='signup:text-sm signup:text-muted-foreground'>{say('sent_help')}</p>
            <div className='signup:flex signup:flex-wrap signup:items-center signup:gap-3'>
                <Button isSecondary disabled={left > 0 || busy} isLoading={busy} onClick={() => void again()} className='signup-again signup:tabular-nums'>
                    {left > 0 ? say('again_in', { seconds: left }) : say('again')}
                </Button>
                {back && (
                    <button type='button' onClick={back} className='signup-other signup:min-h-10 signup:cursor-pointer signup:text-sm signup:text-muted-foreground signup:underline-offset-4 signup:hover:text-foreground signup:hover:underline'>
                        {say('other_address')}
                    </button>
                )}
            </div>
            <p role='status' className='signup:min-h-5 signup:text-sm'>
                {note}
            </p>
        </Message>
    );
}

type Told = { state: 'asking' | 'in' | 'waiting' | 'joined' | 'gone' | 'late' | 'password' | 'stuck' | 'sent'; username?: string; intended?: string };

/** Somebody opened the link from the letter. */
function Confirm({ place, info, say }: { place: Extract<Place, { kind: 'confirm' }>; info: FormInfo; say: Say }) {
    const [told, setTold] = useState<Told>({ state: 'asking' });
    const [values, setValues] = useState<Record<string, string>>({});
    const [wrong, setWrong] = useState<Wrong>({});
    const [busy, setBusy] = useState(false);
    const link = { uuid: place.uuid, token: place.token };

    const ask = async (more: Record<string, string>) => {
        setBusy(true);
        try {
            const { data } = await http.post<Told>('/signup/confirm', { ...link, language: info.language, ...more });
            setWrong({});
            setTold((now) => ({ ...now, ...data }));
            // A full load: the panel starts again as this person.
            if (data.state === 'in') location.assign(data.intended ?? '/');
        } catch (cause) {
            setWrong(whatIsWrong(cause, say));
            setTold((now) => (now.state === 'asking' ? { state: 'stuck' } : now));
        } finally {
            setBusy(false);
        }
    };
    const started = useRef(false);
    useEffect(() => {
        if (started.current) return;
        started.current = true;
        void ask({});
    });
    const again = async () => {
        setBusy(true);
        try {
            await http.post('/signup/again', { ...link, language: info.language });
            setTold({ state: 'sent' });
        } catch (cause) {
            setWrong(whatIsWrong(cause, say));
        } finally {
            setBusy(false);
        }
    };

    if (told.state === 'asking' || told.state === 'in') {
        return (
            <Message title={say(told.state === 'in' ? 'in' : 'confirming')} text={say(told.state === 'in' ? 'in_text' : 'confirming_text')}>
                <Spinner />
            </Message>
        );
    }
    if (told.state === 'sent') return <Sent email='' until={Date.now() + 60_000} say={say} language={info.language} link={link} />;
    if (told.state === 'waiting') return <Message title={say('waiting')} text={say('waiting_text')} />;
    if (told.state === 'joined') return <Message title={say('joined')} text={say('joined_text')} />;
    if (told.state === 'gone') {
        return (
            <Message title={say('gone')} text={say('gone_text')}>
                <a href='#signup' className='signup:inline-block signup:py-2.5 signup:text-sm signup:underline signup:underline-offset-4'>
                    {say('title')}
                </a>
            </Message>
        );
    }
    if (told.state === 'late') {
        return (
            <Message title={say('late')} text={say('late_text')}>
                {wrong[''] && <Loose>{wrong['']}</Loose>}
                <Button isLoading={busy} onClick={() => void again()}>
                    {say('again')}
                </Button>
            </Message>
        );
    }

    // The password, or a new name or invite when the old one is taken by now.
    const needsPassword = told.state === 'password';
    const asksName = !!wrong.username || values.username !== undefined;
    const asksCode = !!wrong.invite || !!wrong.code || values.code !== undefined;
    const send = (event: FormEvent) => {
        event.preventDefault();
        if (!busy) void ask(values);
    };
    const set = (name: string) => (value: string) => setValues((now) => ({ ...now, [name]: value }));
    const loose = wrong[''] ?? wrong.form;

    return (
        <form onSubmit={send} noValidate>
            <Message title={say(needsPassword ? 'its_you' : 'almost')} text={needsPassword ? say('its_you_text', { name: told.username ?? '' }) : say('almost_text')}>
                {needsPassword && <Text name='password' type='password' autoComplete='current-password' label={say('password')} value={values.password ?? ''} onChange={set('password')} error={wrong.password} dir='ltr' />}
                {asksName && <Text name='username' autoComplete='username' label={say('username')} value={values.username ?? ''} onChange={set('username')} error={wrong.username} dir='ltr' />}
                {asksCode && <Text name='code' autoComplete='off' label={say('code')} value={values.code ?? ''} onChange={set('code')} error={wrong.code ?? wrong.invite} dir='ltr' />}
                {loose && <Loose>{loose}</Loose>}
                <Button type='submit' size='xlarge' isLoading={busy} disabled={busy} className='signup:w-full'>
                    {say('go_on')}
                </Button>
            </Message>
        </form>
    );
}

function Message({ title, text, children }: { title: string; text: string; children?: ReactNode }) {
    return (
        <div className='signup-say signup-in signup:space-y-4'>
            <div role='status' className='signup:space-y-1'>
                <h1 className='signup-title signup:text-xl signup:font-semibold signup:text-foreground'>{title}</h1>
                <p className='signup:text-sm signup:text-muted-foreground signup:wrap-anywhere'>{text}</p>
            </div>
            {children}
        </div>
    );
}

function Loose({ children }: { children: ReactNode }) {
    return (
        <p role='alert' tabIndex={-1} className='signup-wrong signup-red signup-in signup:text-sm signup:outline-none'>
            {children}
        </p>
    );
}

function Help({ id, error, help }: { id: string; error?: string; help?: string | null }) {
    const text = error ?? help;

    return text ? (
        <p id={id} className={`signup-help signup-in signup:text-xs ${error ? 'signup-red' : 'signup:text-muted-foreground'}`} key={text}>
            <bdi>{text}</bdi>
        </p>
    ) : null;
}

interface TextProps {
    name: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    help?: string;
    type?: string;
    autoComplete?: string;
    autoCapitalize?: string;
    maxLength?: number;
    dir?: 'ltr';
}

function Text({ name, label, value, onChange, error, help, type = 'text', ...more }: TextProps) {
    const id = `signup-${name}`;
    const shared = { ...more, id, name, $isLight: true, $hasError: !!error, 'aria-invalid': !!error || undefined, 'aria-describedby': error || help ? `${id}-help` : undefined };

    return (
        <div className='signup-field signup:min-w-0 signup:space-y-1.5' data-field={name}>
            <Label isLight htmlFor={id}>
                <bdi>{label}</bdi>
            </Label>
            {type === 'password' && more.autoComplete === 'new-password' ? (
                <PasswordInput {...shared} value={value} onValueChange={onChange} noun={label} />
            ) : (
                <Input {...shared} type={type} value={value} onChange={(event) => onChange(event.target.value)} />
            )}
            <Help id={`${id}-help`} error={error} help={help} />
        </div>
    );
}
