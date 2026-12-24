import { Card } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { userQuery } from '../api';
import { AnswerList } from './People';
import { When } from './parts';
import { useWords } from '../words';

/** On the page of a user: how this person came in, and the answers. Nothing for accounts made another way. */
export default function Answers({ user }: { user: string }) {
    const { t, dir, ready } = useWords();
    const { data } = useQuery({ ...userQuery(user), enabled: /^\d+$/.test(user) });

    if (!data || !ready) return null;

    return (
        <div dir={dir}>
            <Card title={t('title')} className='signup-user signup:mx-4 signup:my-6'>
                <p className='signup:flex signup:flex-wrap signup:gap-x-4 signup:text-sm'>
                    <span>
                        {t('asked')} <When at={data.asked_at} />
                    </span>
                    {data.decided_by && <span>{t('yes_by', { name: data.decided_by })}</span>}
                    {data.invite && <span>{t('with_invite', { invite: data.invite.note || data.invite.code })}</span>}
                </p>
                <AnswerList answers={data.answers} />
            </Card>
        </div>
    );
}
