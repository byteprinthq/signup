import './styles.css';
import { lazy, Suspense } from 'react';
import { definePterodactylExtension, Spinner } from '@pterodactyl/sdk';
import { useWaiting } from './api';
import { usePlace } from './guest/place';
import Way from './guest/Way';
import Welcome from './Welcome';

const Join = lazy(() => import('./guest/Join'));
const Answers = lazy(() => import('./admin/Answers'));

/** The form takes the place of the sign-in form: same page, same frame of the theme. styles.css hides what lies between the two marks. */
function Before() {
    const place = usePlace();

    return place ? (
        <div className='signup-page'>
            <Suspense fallback={<Spinner size='large' centered />}>
                <Join place={place} />
            </Suspense>
        </div>
    ) : null;
}

export default definePterodactylExtension({
    setup({ slots, screens }) {
        slots.register('auth.login.before', Before);
        slots.register('auth.login.form.after', Way);
        slots.register('auth.login.after', () => <span hidden className='signup-end' />);
        slots.register('dashboard.before', Welcome);
        slots.register('panel.users.detail.after', ({ data }) => (
            <Suspense fallback={null}>
                <Answers user={(data as { params: Record<string, string> }).params.id ?? ''} />
            </Suspense>
        ));
        screens.register('main', () => import('./admin/Main'), { badge: useWaiting });
    },
});
