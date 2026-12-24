import { useQuery } from '@tanstack/react-query';
import { formQuery } from './form';

/** The way from the sign-in form to the sign-up form. */
export default function Way() {
    const { data } = useQuery(formQuery(null));

    if (data?.way === 'closed') return null;

    return (
        // As high before it is known as after, so the form below does not jump.
        <p className='signup-way signup:mt-6 signup:min-h-10 signup:text-center signup:text-sm signup:text-muted-foreground'>
            {data && (
                <span className='signup-in'>
                    {data.words.new_here}{' '}
                    <a href='#signup' className='signup-way-link signup:inline-block signup:py-2.5 signup:font-medium signup:text-foreground signup:underline signup:underline-offset-4'>
                        {data.words.title}
                    </a>
                </span>
            )}
        </p>
    );
}
