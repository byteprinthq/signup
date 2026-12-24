import { Button, Input, Select, Switch, TextArea } from '@pterodactyl/sdk';
import type { Field } from '../api';
import { Row } from './parts';
import { useWords } from '../words';

const kinds = ['text', 'choice', 'agree'] as const;
const most = 10;

/** The owner's own questions. */
export default function Fields({ fields, wrong, onChange }: { fields: Field[]; wrong: Record<string, string>; onChange: (fields: Field[]) => void }) {
    const { t } = useWords();
    const change = (at: number, more: Partial<Field>) => onChange(fields.map((one, n) => (n === at ? { ...one, ...more } : one)));
    const move = (at: number, by: number) => {
        const next = [...fields];
        [next[at], next[at + by]] = [next[at + by]!, next[at]!];
        onChange(next);
    };
    const add = (kind: Field['kind']) =>
        // The key ties answers to the question, so it never changes and is never used again.
        onChange([...fields, { key: crypto.getRandomValues(new Uint32Array(2)).reduce((all, one) => all + one.toString(36), '').slice(0, 12).padEnd(4, '0'), kind, label: '', help: '', required: true, options: [], url: '' }]);

    return (
        <div className='signup-fields signup:space-y-3'>
            {fields.map((field, n) => {
                const id = `signup-field-${field.key}`;
                const error = (part: string) => wrong[`fields.${n}.${part}`] ?? Object.entries(wrong).find(([key]) => key.startsWith(`fields.${n}.${part}.`))?.[1];

                return (
                    <fieldset key={field.key} className='signup-question signup-in signup:min-w-0 signup:space-y-4 signup:rounded-lg signup:border signup:border-border signup:p-4'>
                        <legend className='signup:sr-only'>{field.label || t(`field.${field.kind}`)}</legend>
                        <div className='signup:flex signup:flex-wrap signup:items-center signup:justify-between signup:gap-2'>
                            <span className='signup:text-sm signup:font-medium'>{t(`field.${field.kind}`)}</span>
                            <span className='signup:flex signup:flex-wrap signup:gap-2'>
                                <Button isSecondary size='small' disabled={n === 0} onClick={() => move(n, -1)}>
                                    {t('field.up')}
                                </Button>
                                <Button isSecondary size='small' disabled={n === fields.length - 1} onClick={() => move(n, 1)}>
                                    {t('field.down')}
                                </Button>
                                <Button isSecondary size='small' onClick={() => onChange(fields.filter((one) => one !== field))}>
                                    {t('field.remove')}
                                </Button>
                            </span>
                        </div>
                        <Row id={id} label={t(field.kind === 'agree' ? 'field.label_agree' : 'field.label')} error={error('label')}>
                            <Input id={id} value={field.label} maxLength={120} onChange={(event) => change(n, { label: event.target.value })} />
                        </Row>
                        {field.kind === 'agree' ? (
                            <Row id={`${id}-url`} label={t('field.url')} help={t('field.url_help')} error={error('url')}>
                                <Input id={`${id}-url`} dir='ltr' value={field.url ?? ''} maxLength={500} placeholder='https://' onChange={(event) => change(n, { url: event.target.value.trim() })} />
                            </Row>
                        ) : (
                            <Row id={`${id}-help`} label={t('field.help')} error={error('help')}>
                                <Input id={`${id}-help`} value={field.help ?? ''} maxLength={200} onChange={(event) => change(n, { help: event.target.value })} />
                            </Row>
                        )}
                        {field.kind === 'choice' && (
                            <Row id={`${id}-options`} label={t('field.options')} help={t('field.options_help')} error={error('options')}>
                                <TextArea
                                    id={`${id}-options`}
                                    rows={3}
                                    value={field.options.join('\n')}
                                    onChange={(event) => change(n, { options: event.target.value.split('\n') })}
                                    onBlur={() => change(n, { options: [...new Set(field.options.map((one) => one.trim()).filter(Boolean))] })}
                                />
                            </Row>
                        )}
                        <Switch checked={field.required} onChange={(required) => change(n, { required })} label={t('field.required')} controlPosition='end' />
                    </fieldset>
                );
            })}
            {fields.length < most && (
                <div className='signup-add-field signup:w-full signup:sm:w-64'>
                    <label htmlFor='signup-add-field' className='signup:sr-only'>
                        {t('field.add')}
                    </label>
                    <Select id='signup-add-field' value={null} placeholder={t('field.add')} options={kinds.map((value) => ({ value, label: t(`field.${value}`) }))} onChange={(kind) => add(kind as Field['kind'])} />
                </div>
            )}
        </div>
    );
}
