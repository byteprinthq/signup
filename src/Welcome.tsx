import { useState } from 'react';
import { Button, Card, http, httpErrorToHuman, toast, useCurrentUser } from '@pterodactyl/sdk';
import { queryOptions, useQuery, useQueryClient } from '@tanstack/react-query';
import { useWords } from './words';

const path = '/api/client/extensions/signup/welcome';
const welcomeQuery = queryOptions({ queryKey: ['signup', 'welcome'], queryFn: async () => (await http.get<{ text: string | null }>(path)).data.text, staleTime: Infinity });

/** The owner's words for somebody new, until they are closed. Nobody is asked about after two months. */
export default function Welcome() {
    const { t, dir, ready } = useWords();
    const user = useCurrentUser();
    const client = useQueryClient();
    const [busy, setBusy] = useState(false);
    const isNew = !!user && Date.now() - new Date(user.createdAt).getTime() < 60 * 86_400_000;
    const { data } = useQuery({ ...welcomeQuery, enabled: isNew });

    if (!data || !ready) return null;
    const close = async () => {
        setBusy(true);
        try {
            await http.delete(path);
            client.setQueryData(welcomeQuery.queryKey, null);
        } catch (cause) {
            toast.error(httpErrorToHuman(cause));
            setBusy(false);
        }
    };

    return (
        <div dir={dir}>
            <Card title={t('welcome.title')} className='signup-welcome signup-in signup:mb-6'>
                <p className='signup:whitespace-pre-line signup:wrap-anywhere'>
                    <bdi>{data}</bdi>
                </p>
                <Button isSecondary isLoading={busy} onClick={() => void close()} className='signup:mt-4'>
                    {t('welcome.close')}
                </Button>
            </Card>
        </div>
    );
}
