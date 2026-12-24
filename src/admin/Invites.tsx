import { useState, type FormEvent } from 'react';
import { Button, Card, CopyOnClick, Dialog, http, httpErrorToHuman, Input, NumberInput, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { base, invitesQuery, fieldProblems, type Invite, type Overview } from '../api';
import { Dot, Inside, Pending, Row, When } from './parts';
import { useWords } from '../words';

export default function Invites({ way }: { way: Overview['way'] }) {
    const { t } = useWords();
    const { data, error, refetch } = useQuery(invitesQuery);
    const [adding, setAdding] = useState(false);

    return (
        <Card title={t('tab.invites')} actions={data?.length ? <Button onClick={() => setAdding(true)}>{t('invite.new')}</Button> : undefined} className='signup-invites'>
            <p className='signup:text-sm signup:text-muted-foreground'>{t(way === 'closed' ? 'invite.closed' : 'invite.about')}</p>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.length ? (
                <ul className='signup:mt-2 signup:divide-y signup:divide-border'>
                    {data.map((invite) => (
                        <Item key={invite.id} invite={invite} />
                    ))}
                </ul>
            ) : (
                <Button onClick={() => setAdding(true)} className='signup:mt-4'>
                    {t('invite.new')}
                </Button>
            )}
            <Dialog open={adding} onClose={() => setAdding(false)} title={t('invite.new')}>
                <Inside>
                    {adding && <Add done={() => setAdding(false)} />}
                </Inside>
            </Dialog>
        </Card>
    );
}

function Item({ invite }: { invite: Invite }) {
    const { t } = useWords();
    const client = useQueryClient();
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const remove = async () => {
        setBusy(true);
        try {
            await http.delete(`${base}/invites/${invite.id}`);
            setAsking(false);
        } catch (cause) {
            toast.error(httpErrorToHuman(cause));
        } finally {
            setBusy(false);
            void client.invalidateQueries({ queryKey: ['signup'] });
        }
    };

    return (
        <li className='signup-invite signup:flex signup:flex-col signup:gap-3 signup:py-4 signup:sm:flex-row signup:sm:items-center signup:sm:justify-between'>
            <div className='signup:min-w-0 signup:space-y-1'>
                <p className='signup:flex signup:flex-wrap signup:items-center signup:gap-x-2.5'>
                    <Dot tone={invite.open ? 'good' : 'quiet'} />
                    <bdi className='signup-code signup:font-mono signup:text-sm signup:wrap-anywhere'>{invite.code}</bdi>
                    {invite.note && <span className='signup:wrap-anywhere'><bdi>{invite.note}</bdi></span>}
                </p>
                <p className='signup:flex signup:flex-wrap signup:gap-x-4 signup:text-sm signup:text-muted-foreground signup:tabular-nums'>
                    <span>{invite.uses === null ? t('invite.used', { used: invite.used }) : t('invite.used_of', { used: invite.used, uses: invite.uses })}</span>
                    {invite.ends_at && (
                        <span>
                            {t(new Date(invite.ends_at) > new Date() ? 'invite.until' : 'invite.ended')} <When at={invite.ends_at} />
                        </span>
                    )}
                    {invite.uses !== null && invite.used >= invite.uses && <span>{t('invite.over')}</span>}
                </p>
            </div>
            <div className='signup:flex signup:shrink-0 signup:gap-2'>
                <Button isSecondary onClick={() => setAsking(true)} aria-label={`${t('invite.remove')} ${invite.code}`}>
                    {t('invite.remove')}
                </Button>
                {invite.open && (
                    <CopyOnClick text={invite.link}>
                        <Button aria-label={`${t('copy_link')} ${invite.code}`}>{t('copy_link')}</Button>
                    </CopyOnClick>
                )}
            </div>
            <Dialog open={asking} onClose={() => !busy && setAsking(false)} title={t('invite.ask')}>
                <Inside>
                    <p className='signup:text-sm'>{t('invite.ask_text', { code: invite.code })}</p>
                    <div className='signup:mt-6 signup:flex signup:flex-wrap signup:justify-end signup:gap-3'>
                        <Button isSecondary disabled={busy} onClick={() => setAsking(false)}>
                            {t('cancel')}
                        </Button>
                        <Button color='red' isLoading={busy} onClick={() => void remove()}>
                            {t('invite.remove')}
                        </Button>
                    </div>
                </Inside>
            </Dialog>
        </li>
    );
}

function Add({ done }: { done: () => void }) {
    const { t } = useWords();
    const client = useQueryClient();
    const [note, setNote] = useState('');
    const [uses, setUses] = useState<number | null>(1);
    const [until, setUntil] = useState('');
    const [code, setCode] = useState('');
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const add = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        try {
            // Good until the end of the day that was chosen, by the clock of the person who chose it.
            const { data } = await http.post<Invite>(`${base}/invites`, { note, uses, code: code || null, ends_at: until ? new Date(`${until}T23:59:59`).toISOString() : null });
            await client.invalidateQueries({ queryKey: ['signup'] });
            toast.success(t('invite.made', { code: data.code }));
            done();
        } catch (cause) {
            setWrong(fieldProblems(cause, t));
            setBusy(false);
        }
    };

    return (
        <form onSubmit={(event) => void add(event)} noValidate className='signup-add signup:space-y-4'>
            <Row id='signup-note' label={t('invite.note')} help={t('invite.note_help')} error={wrong.note}>
                <Input id='signup-note' value={note} maxLength={120} onChange={(event) => setNote(event.target.value)} />
            </Row>
            <div className='signup:grid signup:gap-4 signup:sm:grid-cols-2'>
                <Row id='signup-uses' label={t('invite.uses')} help={t('invite.uses_help')} error={wrong.uses}>
                    <NumberInput id='signup-uses' value={uses} min={1} max={1000000} onValueChange={setUses} />
                </Row>
                <Row id='signup-until' label={t('invite.end')} help={t('invite.end_help')} error={wrong.ends_at}>
                    <Input id='signup-until' type='date' value={until} onChange={(event) => setUntil(event.target.value)} />
                </Row>
            </div>
            <Row id='signup-own' label={t('invite.own')} help={t('invite.own_help')} error={wrong.code}>
                <Input id='signup-own' value={code} maxLength={40} dir='ltr' autoComplete='off' onChange={(event) => setCode(event.target.value)} />
            </Row>
            {wrong[''] && (
                <p role='alert' className='signup-red signup:text-sm'>
                    {wrong['']}
                </p>
            )}
            <div className='signup:flex signup:flex-wrap signup:justify-end signup:gap-3 signup:pt-2'>
                <Button isSecondary disabled={busy} onClick={done}>
                    {t('cancel')}
                </Button>
                <Button type='submit' isLoading={busy}>
                    {t('invite.add')}
                </Button>
            </div>
        </form>
    );
}
