import type { ReactNode } from 'react';
import { useWords } from '../words';
import { Button, httpErrorToHuman, Label, Spinner } from '@pterodactyl/sdk';
import { mark } from '../mark';

/** A moment in the language of the panel. The full time stands in the title. */
export function When({ at }: { at: string }) {
    const { locale } = useWords();
    const date = new Date(at);
    // American English would put the month first.
    const how = locale.startsWith('en') ? 'en-GB' : locale;

    return (
        <time dateTime={at} title={date.toLocaleString(how, { dateStyle: 'long', timeStyle: 'short' })} className='signup:whitespace-nowrap signup:tabular-nums'>
            <bdi>{date.toLocaleDateString(how, { day: 'numeric', month: 'short', year: 'numeric' })}</bdi>
        </time>
    );
}

/** A dialog stands outside of our page, so what lies in it needs our look and direction once more. */
export function Inside({ children }: { children: ReactNode }) {
    const { dir } = useWords();

    return (
        <div ref={mark} dir={dir} className='signup-dialog'>
            {children}
        </div>
    );
}

/** A small dot: accent, warning, success or quiet. */
export function Dot({ tone }: { tone: 'good' | 'wait' | 'bad' | 'quiet' }) {
    const colour = { good: 'signup:bg-success', wait: 'signup:bg-warning', bad: 'signup:bg-destructive', quiet: 'signup:bg-muted-foreground' }[tone];

    return <span aria-hidden className={`signup-dot signup:inline-block signup:size-2 signup:shrink-0 signup:rounded-full ${colour}`} />;
}

/** Loading, or what went wrong with a way to try again. */
export function Pending({ error, again }: { error: unknown; again: () => void }) {
    const { t } = useWords();

    return error ? (
        <div role='alert' className='signup-problem signup:flex signup:flex-wrap signup:items-center signup:justify-between signup:gap-4 signup:py-4'>
            <p>{httpErrorToHuman(error)}</p>
            <Button onClick={again}>{t('again')}</Button>
        </div>
    ) : (
        <div className='signup:py-8'>
            <Spinner centered />
        </div>
    );
}

/** A question with its field, its help and what is wrong with it. */
export function Row({ id, label, help, error, children, className = '' }: { id?: string; label: string; help?: string; error?: string; children: ReactNode; className?: string }) {
    return (
        <div className={`signup-field signup:min-w-0 signup:space-y-1.5 ${className}`}>
            <Label as={id ? 'label' : 'span'} {...(id ? { htmlFor: id } : {})}>
                {label}
            </Label>
            {children}
            {(error ?? help) && <p className={`signup-help signup:text-xs signup:text-pretty ${error ? 'signup-wrong signup-red' : 'signup:text-muted-foreground'}`}>{error ?? help}</p>}
        </div>
    );
}
