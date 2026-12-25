import { useState } from 'react';
import { Button, Card, Dialog, http, httpErrorToHuman, Input, PanelLink, Select, TextArea, toast, useDebouncedCallback } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { base, peopleQuery, type Answer, type Overview, type Person, type State } from '../api';
import { languages } from '../guest/form';
import { problemWords } from './Main';
import { Dot, Inside, Pending, Row, When } from './parts';
import { useWords } from '../words';

/** Whoever waits stands on top. Below: everybody else, by what became of them. */
export default function People({ overview }: { overview: Overview }) {
    const { t } = useWords();

    return (
        <div className='signup:space-y-6'>
            {(overview.waiting > 0 || overview.way === 'approval') && (
                <section aria-label={t('waiting.title')}>
                    <Card title={t('waiting.title')} className='signup-waiting'>
                        <List state='waiting' empty={t('waiting.none')} />
                    </Card>
                </section>
            )}
            <Everybody overview={overview} />
        </div>
    );
}

function Everybody({ overview }: { overview: Overview }) {
    const { t } = useWords();
    const [state, setState] = useState<State>('joined');
    const [search, setSearch] = useState('');
    const [typed, setTyped] = useState('');
    const later = useDebouncedCallback(setSearch, 300);
    const counts = { joined: overview.joined, new: overview.new, refused: overview.refused };

    return (
        <Card title={t('everybody')} className='signup-everybody'>
            <div className='signup:mb-2 signup:grid signup:gap-3 signup:sm:grid-cols-[14rem_1fr]'>
                <label className='signup:sr-only' htmlFor='signup-state'>
                    {t('show')}
                </label>
                <Select id='signup-state' value={state} options={(['joined', 'new', 'refused'] as const).map((value) => ({ value, label: `${t(`state.${value}`)} (${counts[value]})` }))} onChange={(value) => setState(value as State)} />
                <Input
                    type='search'
                    aria-label={t('search')}
                    placeholder={t('search')}
                    value={typed}
                    onChange={(event) => {
                        setTyped(event.target.value);
                        later(event.target.value.trim());
                    }}
                />
            </div>
            <List key={`${state} ${search}`} state={state} search={search} empty={search ? t('nobody_found') : t(`empty.${state}`)} />
        </Card>
    );
}

function List({ state, search = '', empty }: { state: State; search?: string; empty: string }) {
    const [page, setPage] = useState(1);
    const { data, error, refetch } = useQuery(peopleQuery(state, page, search));

    if (!data) return <Pending error={error} again={() => void refetch()} />;
    if (!data.people.length) return <p className='signup-empty signup:py-4 signup:text-sm signup:text-muted-foreground'>{empty}</p>;

    return (
        <>
            <ul className='signup-people signup:divide-y signup:divide-border'>
                {data.people.map((person) => (
                    <Item key={person.id} person={person} />
                ))}
            </ul>
            {data.total > data.per_page && <Pages page={data.page} of={Math.ceil(data.total / data.per_page)} go={setPage} />}
        </>
    );
}

function Pages({ page, of, go }: { page: number; of: number; go: (page: number) => void }) {
    const { t } = useWords();

    return (
        <nav aria-label={t('pages')} className='signup-pages signup:mt-4 signup:flex signup:items-center signup:justify-between signup:gap-3 signup:text-sm signup:tabular-nums'>
            <Button isSecondary disabled={page <= 1} onClick={() => go(page - 1)}>
                {t('before')}
            </Button>
            <span>{t('page', { page, of })}</span>
            <Button isSecondary disabled={page >= of} onClick={() => go(page + 1)}>
                {t('after')}
            </Button>
        </nav>
    );
}

function Item({ person }: { person: Person }) {
    const { t } = useWords();
    const client = useQueryClient();
    const [asking, setAsking] = useState<'yes' | 'no' | null>(null);
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const open = person.state === 'waiting' || person.state === 'new';

    const decide = async (what: 'yes' | 'no') => {
        setBusy(true);
        try {
            await http.post(`${base}/people/${person.id}/${what}`, what === 'no' ? { reason } : {});
            toast.success(t(what === 'yes' ? 'did.yes' : 'did.no', { name: person.username }));
            setAsking(null);
        } catch (cause) {
            toast.error(httpErrorToHuman(cause));
        } finally {
            setBusy(false);
            void client.invalidateQueries({ queryKey: ['signup'] });
        }
    };

    return (
        <li className='signup-person signup:flex signup:flex-col signup:gap-3 signup:py-4 signup:sm:flex-row signup:sm:items-start signup:sm:justify-between' data-state={person.state}>
            <div className='signup:min-w-0 signup:space-y-1'>
                <p className='signup:flex signup:flex-wrap signup:items-baseline signup:gap-x-2.5 signup:gap-y-0.5'>
                    <span className='signup-name signup:font-medium signup:wrap-anywhere'>
                        {person.user ? (
                            <PanelLink destination={{ to: '/panel/users/$id', params: { id: String(person.user.id) } }} className='signup-tap signup:underline-offset-4 signup:hover:underline'>
                                <bdi>{person.username}</bdi>
                            </PanelLink>
                        ) : (
                            <bdi>{person.username}</bdi>
                        )}
                    </span>
                    <span className='signup:text-sm signup:text-muted-foreground signup:wrap-anywhere'>{person.name && (
                            <>
                                <bdi>{person.name}</bdi>,{' '}
                            </>
                        )}
                        <bdi>{person.email}</bdi></span>
                </p>
                <p className='signup:flex signup:flex-wrap signup:gap-x-4 signup:gap-y-0.5 signup:text-sm signup:text-muted-foreground'>
                    <span>
                        {t('asked')} <When at={person.asked_at} />
                    </span>
                    {person.decided_by && <span>{t(person.state === 'refused' ? 'no_by' : 'yes_by', { name: person.decided_by })}</span>}
                    {person.invite && <span className='signup:wrap-anywhere'>{t('with_invite', { invite: person.invite.note || person.invite.code })}</span>}
                    {open && <span>{languages[person.language] ?? person.language}</span>}
                </p>
                {person.server_problem && (
                    <p className='signup:flex signup:items-baseline signup:gap-2 signup:text-sm'>
                        <Dot tone='wait' />
                        {t('server_none', { why: problemWords(t, person.server_problem) })}
                    </p>
                )}
                <AnswerList answers={person.answers} />
            </div>
            {open && (
                <div className='signup:flex signup:shrink-0 signup:gap-2'>
                    <Button isSecondary disabled={busy} onClick={() => setAsking('no')} className='signup-no'>
                        {t(person.state === 'new' ? 'forget' : 'no')}
                    </Button>
                    <Button isLoading={busy && !asking} disabled={busy} onClick={() => (person.state === 'new' ? setAsking('yes') : void decide('yes'))} className='signup-yes'>
                        {t('yes')}
                    </Button>
                </div>
            )}
            <Dialog open={asking !== null} onClose={() => !busy && setAsking(null)} title={t(asking === 'yes' ? 'ask_yes' : person.state === 'new' ? 'ask_forget' : 'ask_no', { name: person.username })} preventExternalClose={asking === 'no' && reason.trim() !== ''}>
                <Inside>
                    <p className='signup:text-sm'>{t(asking === 'yes' ? 'ask_yes_text' : person.state === 'new' ? 'ask_forget_text' : 'ask_no_text', { email: person.email })}</p>
                    {asking === 'no' && person.state === 'waiting' && (
                        <Row id={`signup-reason-${person.id}`} label={t('reason')} help={t('reason_help')} className='signup:mt-4'>
                            <TextArea id={`signup-reason-${person.id}`} rows={3} maxLength={500} value={reason} onChange={(event) => setReason(event.target.value)} />
                        </Row>
                    )}
                    <div className='signup:mt-6 signup:flex signup:flex-wrap signup:justify-end signup:gap-3'>
                        <Button isSecondary disabled={busy} onClick={() => setAsking(null)}>
                            {t('cancel')}
                        </Button>
                        <Button color={asking === 'no' ? 'red' : undefined} isLoading={busy} onClick={() => asking && void decide(asking)}>
                            {t(asking === 'yes' ? 'yes' : person.state === 'new' ? 'forget' : 'no')}
                        </Button>
                    </div>
                </Inside>
            </Dialog>
        </li>
    );
}

/** What somebody answered to the owner's own questions. */
export function AnswerList({ answers }: { answers: Answer[] }) {
    const { t } = useWords();

    return answers.length ? (
        <dl className='signup-answers signup:mt-2 signup:grid signup:gap-x-4 signup:gap-y-1 signup:text-sm signup:sm:grid-cols-[minmax(0,14rem)_1fr]'>
            {answers.map((one) => (
                <div key={one.key} className='signup:contents'>
                    <dt className='signup:text-muted-foreground signup:wrap-anywhere'>
                        <bdi>{one.label}</bdi>
                    </dt>
                    <dd className='signup:mb-1.5 signup:sm:mb-0 signup:whitespace-pre-line signup:wrap-anywhere'>{one.value === true ? t('agreed') : <bdi>{one.value}</bdi>}</dd>
                </div>
            ))}
        </dl>
    ) : null;
}
