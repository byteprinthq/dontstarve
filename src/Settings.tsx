import { Alert, Button, Card, Input, Select, Switch, toast, useNavigationBlocker, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { sure } from './address';
import { useChange, useRead, type Row, type Sheet, type Value } from './api';
import { Change, Past } from './Changing';
import { Ask, Dot, Line, Name, Pending, Quiet, Small } from './ui';
import { useWords } from './words';

const GROUPS = ['server', 'rules', 'listing', 'technical'];
const same = (one: Value, other: Value) => one === other;

/** What a setting and its values are called: the usual ones have words, the others keep the name they have in the file. */
export function useNames() {
    const { t } = useWords();
    // Some names say it all and have no sentence of their own; the name of a word is never shown to people.
    const word = (key: string) => { const found = t(key); return found === key ? '' : found; };
    const choice = (value: string) => word(`choice.${value}`) || value;
    return {
        name: (row: { key: string; group: string }) => (row.group !== 'silent' && word(`set.${row.key}`)) || row.key,
        help: (row: { key: string; group: string }) => (row.group !== 'silent' ? word(`help.${row.key}`) : ''),
        choice,
        said: (row: Row, value: Value): string =>
            row.kind === 'secret' ? t('settings.hidden') : typeof value === 'boolean' ? t(value ? 'on' : 'off') : value === null || value === '' ? t('settings.none') : row.kind === 'choice' ? choice(String(value)) : String(value),
        /** For the list of differences, where only the name and the value of the file are known. */
        past: (name: string, value?: string) => {
            const key = name.replace(/^.*\./, '');
            return value === undefined ? word(`set.${key}`) || key : /^(true|false)$/i.test(value) ? t(value.toLowerCase() === 'true' ? 'on' : 'off') : ['game_mode', 'cluster_intention'].includes(key) ? choice(value) : value;
        },
    };
}

function Field({ row, value, disabled, onChange }: { row: Row; value: Value; disabled?: boolean; onChange: (value: Value) => void }) {
    const { t } = useWords();
    const { choice } = useNames();
    const id = `dstar-${row.id}`;
    const off = disabled || !row.open;
    if (row.kind === 'switch') return <Switch checked={value === true} disabled={off} onChange={onChange} label={t(value ? 'on' : 'off')} />;
    if (row.kind === 'choice') return <Select id={id} disabled={off} value={String(value ?? '')} onChange={(next) => onChange(String(next))} options={row.choices.map((one) => ({ value: one, label: choice(one) }))} />;
    if (row.kind === 'whole') return <Input id={id} type='number' dir='ltr' inputMode='numeric' disabled={off} min={row.min ?? undefined} max={row.max ?? undefined} step={1} aria-invalid={wrong(row, value)} value={value === null ? '' : String(value)} onChange={(event) => onChange(event.target.value === '' ? null : Number(event.target.value))} />;
    if (row.kind === 'secret') return <Input id={id} type='password' autoComplete='new-password' maxLength={200} disabled={off} placeholder={t(row.set ? 'settings.is_set' : 'settings.not_set')} value={String(value ?? '')} onChange={(event) => onChange(event.target.value)} />;
    return <Input id={id} dir='auto' maxLength={500} disabled={off} value={String(value ?? '')} onChange={(event) => onChange(event.target.value)} />;
}
const wrong = (row: Row, value: Value) => row.kind === 'whole' && (typeof value !== 'number' || (row.min !== null && value < row.min) || (row.max !== null && value > row.max) || !Number.isInteger(value));

/** The key from Klei. It can be set; nobody can read it here again. */
function Token({ data }: { data: Sheet }) {
    const { t } = useWords();
    const writes = useServerPermission('file.update');
    const [open, setOpen] = useState(false);
    const [text, setText] = useState('');
    const close = () => { save.reset(); setText(''); setOpen(false); };
    const save = useChange((api) => api.send('post', 'token', { token: text }), () => { toast.success(t(data.state === 'offline' ? 'saved' : 'restart.waits')); setText(''); setOpen(false); });
    const token = data.token;
    if (!token) return null;
    return (
        <Card title={t('token.title')}>
            <p><Dot tone={!token.set || token.odd ? 'bad' : 'good'} />{t(!token.set ? 'token.none' : token.odd ? 'token.odd' : 'token.set')}</p>
            <Quiet>{t('token.about')}</Quiet>
            {writes && (
                <div className='dstar-bar'>
                    <Button isSecondary color='grey' className='dstar-text' onClick={() => setOpen(true)}>{t(token.set ? 'token.change' : 'token.give')}</Button>
                    <Past area='token' list={token.before} state={data.state} />
                </div>
            )}
            <Ask open={open} title={t(token.set ? 'token.change' : 'token.give')} go={t('save')} pending={save.isPending} error={save.error} disabled={text.trim().length < 20} onClose={close} onGo={() => save.mutate()}>
                <Quiet>{t('token.where')}</Quiet>
                <Line id='dstar-token' label={t('token.word')} help={t('token.kept')}>
                    <Input id='dstar-token' type='password' autoComplete='off' dir='ltr' maxLength={600} value={text} onChange={(event) => setText(event.target.value)} />
                </Line>
            </Ask>
        </Card>
    );
}

export function Settings() {
    const { t, dir } = useWords();
    const { name, help, said, past } = useNames();
    const writes = useServerPermission('file.update');
    const query = useRead<Sheet>('settings', 'settings');
    const [values, setValues] = useState<Record<string, Value>>({});
    const [search, setSearch] = useState('');
    const [only, setOnly] = useState(false);
    const [review, setReview] = useState(false);
    const [closed, setClosed] = useState<string[]>(['technical', 'silent']);
    // Asked before the browser goes elsewhere, also to another tab of this page.
    useNavigationBlocker(() => !!query.data?.rows.some((row) => row.id in values && !same(values[row.id]!, row.kind === 'secret' ? '' : row.value)), { confirm: sure(t('leave_page')) });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    if (data.trouble === 'missing') return <div className='dstar-stack'><Token data={data} /><Card title={t('tabs.settings')}><Quiet>{t('checks.no_config')}</Quiet><Quiet>{t('settings.expected', { folder: data.folder })}</Quiet></Card></div>;

    const now = (row: Row): Value => (row.id in values ? values[row.id]! : row.kind === 'secret' ? '' : row.value);
    const changed = data.rows.filter((row) => row.id in values && (row.kind === 'secret' || !same(values[row.id]!, row.value)));
    const set = (row: Row, value: Value) => setValues((old) => ({ ...old, [row.id]: value }));
    const drop = (id: string) => setValues((old) => Object.fromEntries(Object.entries(old).filter(([key]) => key !== id)));
    const bad = changed.filter((row) => wrong(row, now(row)));
    const wanted = search.trim().toLocaleLowerCase();
    const shown = data.rows.filter((row) => (!only || !row.same || row.id in values) && (!wanted || `${name(row)} ${row.id} ${help(row)}`.toLocaleLowerCase().includes(wanted)));
    // Each world has its own group; what nobody here can explain comes last.
    const groups = [...GROUPS.map((id) => ({ id, title: t(`group.${id}`), rows: shown.filter((row) => row.group === id) })), ...data.shards.map((shard) => ({ id: `world-${shard}`, title: t('group.world', { name: shard }), rows: shown.filter((row) => row.group === 'world' && row.shard === shard) })), { id: 'silent', title: t('group.silent'), rows: shown.filter((row) => row.group === 'silent') }].filter((one) => one.rows.length > 0);

    return (
        <div className='dstar-stack'>
            {data.trouble === 'broken' && <Alert type='warning'>{t('settings.broken')}</Alert>}
            <Token data={data} />
            <Quiet>{t('settings.about')}</Quiet>
            <div className='dstar-bar'>
                <Input type='search' aria-label={t('settings.search')} placeholder={t('settings.search')} value={search} onChange={(event) => setSearch(event.target.value)} />
                <Small aria-pressed={only} onClick={() => setOnly(!only)}>{t('settings.only')}</Small>
                {writes && <Past area='settings' list={data.before} state={data.state} said={past} />}
            </div>
            {shown.length === 0 && data.trouble === null && <Quiet>{t('settings.nothing')}</Quiet>}
            {groups.map((group) => {
                const open = !!wanted || only || !closed.includes(group.id);
                return (
                    <section key={group.id} className='dstar-group'>
                        <h3>
                            <button type='button' aria-expanded={open} aria-controls={`dstar-group-${group.id}`} onClick={() => setClosed(closed.includes(group.id) ? closed.filter((one) => one !== group.id) : [...closed, group.id])}>
                                <span>{group.title}</span>
                                <span className='dstar-tag'>{t('settings.count', { count: group.rows.length })}</span>
                            </button>
                        </h3>
                        {open && (
                            <div id={`dstar-group-${group.id}`} className='dstar-fields'>
                                {group.id === 'silent' && <Quiet>{t('settings.silent')}</Quiet>}
                                {group.rows.map((row) => (
                                    <div key={row.id} className='dstar-field'>
                                        <div className='dstar-about'>
                                            <label id={`dstar-${row.id}-label`} htmlFor={`dstar-${row.id}`}>
                                                {changed.includes(row) && <Dot tone='warn' />}
                                                <bdi dir={row.group === 'silent' ? 'ltr' : undefined}>{name(row)}</bdi>
                                            </label>
                                            {help(row) && <Quiet>{help(row)}</Quiet>}
                                            <Quiet>{[row.min !== null && row.max !== null && t('settings.range', { min: row.min, max: row.max }), !row.same && row.kind !== 'secret' && row.usual !== null && t('settings.usual', { value: said(row, row.usual) })].filter(Boolean).join(' ')}</Quiet>
                                            {!row.open && <Quiet>{t(row.shut ? 'settings.shut' : 'settings.fixed')}</Quiet>}
                                        </div>
                                        <div className='dstar-control'>
                                            <Field row={row} value={now(row)} disabled={!writes} onChange={(value) => (row.kind === 'secret' && value === '' ? drop(row.id) : set(row, value))} />
                                            {row.key === 'cluster_password' && row.set && row.open && writes && <button type='button' className='dstar-link' onClick={() => set(row, '')}>{t(values[row.id] === '' ? 'settings.taken' : 'settings.take')}</button>}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                );
            })}
            {changed.length > 0 && (
                <div className='dstar-save'>
                    <span>{t('settings.changed', { count: changed.length })}</span>
                    <Button isSecondary color='grey' className='dstar-text' onClick={() => setValues({})}>{t('discard')}</Button>
                    <Button disabled={bad.length > 0} onClick={() => setReview(true)}>{t('review')}</Button>
                </div>
            )}
            <Change open={review} title={t('settings.ask')} go={t('save')} state={data.state} later run={(api, how) => api.send('post', 'settings', { ...how, mark: data.mark, values: Object.fromEntries(changed.map((row) => [row.id, now(row)])) })} onClose={() => setReview(false)} onDone={() => setValues({})}>
                <ul className='dstar-list dstar-scroll' dir={dir}>
                    {changed.map((row) => (
                        <li key={row.id}>
                            <span><bdi>{name(row)}</bdi>{row.shard && <span className='dstar-tag'><Name>{row.shard}</Name></span>}</span>
                            <strong><Name>{said(row, now(row))}</Name></strong>
                            {row.kind !== 'secret' && <span className='dstar-was'>{t('settings.was', { value: said(row, row.value) })}</span>}
                        </li>
                    ))}
                </ul>
            </Change>
        </div>
    );
}
