import { useEffect, useState } from 'react';
import { Alert, Button, CopyOnClick, PageContentBlock, PageHeading, Stat, Spinner } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { overviewQuery, type Overview } from '../api';
import Invites from './Invites';
import { Dot, Pending } from './parts';
import { useWords } from '../words';
import People from './People';
import Settings from './Settings';
import { useAddress } from '../step';

const tabs = ['people', 'invites', 'settings'] as const;

export default function Main() {
    const { t, dir, ready } = useWords();
    const { data, error, refetch } = useQuery(overviewQuery);
    const [asked, go] = useAddress('tab');
    const tab = tabs.find((one) => one === asked) ?? 'people';
    const [dirty, setDirty] = useState(false);

    // The settings ask before they are left with changes. After that nothing is unsaved any more.
    useEffect(() => setDirty(false), [tab]);

    if (!ready) {
        return (
            <PageContentBlock title='Sign-up'>
                <Spinner size='large' centered />
            </PageContentBlock>
        );
    }

    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir}>
                <PageHeading title={t('title')} description={t('about')} />
            </div>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : (
                <div dir={dir} className='signup-admin signup:space-y-6'>
                    <Glance data={data} open={() => go('settings')} />
                    <div role='tablist' aria-label={t('title')} className='signup-tabs signup:flex signup:gap-6 signup:border-b signup:border-border'>
                        {tabs.map((one, n) => (
                            <button
                                key={one}
                                type='button'
                                role='tab'
                                id={`signup-tab-${one}`}
                                aria-selected={tab === one}
                                aria-controls='signup-panel'
                                tabIndex={tab === one ? 0 : -1}
                                onClick={() => go(one)}
                                onKeyDown={(event) => {
                                    const step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
                                    if (!step) return;
                                    const next = tabs[(n + (getComputedStyle(event.currentTarget).direction === 'rtl' ? -step : step) + tabs.length) % tabs.length]!;
                                    go(next, true);
                                    document.getElementById(`signup-tab-${next}`)?.focus();
                                }}
                                className={`signup-tab signup:-mb-px signup:min-h-10 signup:cursor-pointer signup:border-b-2 signup:text-sm signup:font-medium signup:transition-colors signup:duration-150 ${tab === one ? 'signup:border-primary signup:text-foreground' : 'signup:border-transparent signup:text-muted-foreground signup:hover:text-foreground'}`}
                            >
                                {t(`tab.${one}`)}
                            </button>
                        ))}
                    </div>
                    <div role='tabpanel' id='signup-panel' aria-labelledby={`signup-tab-${tab}`} key={tab} className='signup-in'>
                        {tab === 'people' ? <People overview={data} /> : tab === 'invites' ? <Invites way={data.way} /> : <Settings onDirty={setDirty} dirty={dirty} />}
                    </div>
                </div>
            )}
        </PageContentBlock>
    );
}

/** Who may come in, how to send them there, and how many did. */
function Glance({ data, open }: { data: Overview; open: () => void }) {
    const { t } = useWords();
    const problem = data.server?.problem;

    return (
        <>
            {!data.mail && (
                <Alert type='warning' className='signup-no-mail'>
                    {t('no_mail')}
                </Alert>
            )}
            {problem && (
                <Alert type='warning' className='signup-no-server'>
                    {t('server_stuck', { why: problemWords(t, problem) })}
                </Alert>
            )}
            <div className='signup-now signup:flex signup:flex-wrap signup:items-center signup:justify-between signup:gap-3'>
                <p className='signup:flex signup:items-center signup:gap-2.5'>
                    <Dot tone={data.way === 'closed' ? 'quiet' : 'good'} />
                    <button type='button' onClick={open} className='signup:min-h-10 signup:cursor-pointer signup:text-start signup:underline-offset-4 signup:hover:underline'>
                        {t(`now.${data.way}`)}
                    </button>
                </p>
                {data.way !== 'closed' && (
                    <CopyOnClick text={data.link}>
                        <Button isSecondary className='signup-copy'>
                            {t('copy_link')}
                        </Button>
                    </CopyOnClick>
                )}
            </div>
            <div className='signup-numbers signup:grid signup:grid-cols-2 signup:gap-3 signup:lg:grid-cols-4'>
                <Stat label={t('number.waiting')} value={data.waiting} tone={data.waiting ? 'warning' : undefined} />
                <Stat label={t('number.week')} value={data.week} />
                <Stat label={t('number.joined')} value={data.joined} />
                {data.server ? <Stat label={t('number.servers')} value={data.server.made} limit={`/ ${data.server.limit}`} /> : <Stat label={t('number.new')} value={data.new} />}
            </div>
        </>
    );
}

const known = ['full', 'no_egg', 'no_image', 'no_room', 'no_port', 'node'];

/** Why there was no server: one of our words, or the panel's own sentence about the template. */
export const problemWords = (t: (key: string) => string, problem: string) => (known.includes(problem) ? t(`problem.${problem}`) : problem);
