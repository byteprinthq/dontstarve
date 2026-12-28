import { Alert, Button, Card, Input, Select, Switch, useNavigationBlocker, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { sure } from './address';
import { useApi, useChange, useRead, type Mod, type ModOptions, type Mods as Data, type Value } from './api';
import { Change, Past } from './Changing';
import { Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { listed, useWords } from './words';
import { useQuery } from '@tanstack/react-query';

type Found = { id: string; name: string; fits: boolean; side: string };

export function Mods() {
    const { t, locale } = useWords();
    const writes = useServerPermission('file.update');
    const query = useRead<Data>('mods', 'mods');
    const [turned, setTurned] = useState<Record<string, boolean>>({});
    const [review, setReview] = useState(false);
    const [typed, setTyped] = useState('');
    const [found, setFound] = useState<Found[] | null>(null);
    const [drop, setDrop] = useState<Mod | null>(null);
    const [open, setOpen] = useState<Mod | null>(null);
    const find = useChange<{ mods: Found[] }>((api) => api.get('mods/find', { typed }), (data) => setFound(data.mods));
    const data = query.data;
    const changed = data?.mods.filter((one) => one.name in turned && turned[one.name] !== one.on) ?? [];
    useNavigationBlocker(() => changed.length > 0, { confirm: sure(t('leave_page')) });
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const title = (one: Mod) => one.title ?? one.name;
    const can = writes && data.trouble.length === 0;
    const there = new Set(data.mods.map((one) => one.id));
    const fresh = found?.filter((one) => one.fits && one.side !== 'player' && !there.has(one.id)) ?? [];
    return (
        <div className='dstar-stack'>
            {!data.open && <Quiet>{t('stops.plan')}</Quiet>}
            {data.trouble.length > 0 && <Alert type='warning'>{t('checks.lua_mods', { name: data.trouble[0]! })}</Alert>}
            <Card title={t('mods.title')}>
                <Quiet>{t('mods.about')}</Quiet>
                {data.mods.length === 0 ? <Quiet>{t('mods.empty')}</Quiet> : (
                    <ul className='dstar-rows'>
                        {data.mods.map((one) => {
                            const on = turned[one.name] ?? one.on;
                            return (
                                <Row key={one.name} title={<Name>{title(one)}</Name>} about={listed([one.id ?? t('mods.own'), ...(one.side === 'both' ? [t('mods.both')] : one.side === 'server' ? [t('mods.server')] : one.side === 'player' ? [t('mods.player')] : []), ...(one.known ? [] : [t('mods.unknown')]), ...(one.alike ? [] : [t('mods.unlike')]), ...(one.here ? [] : [t('mods.not_here')]), ...(one.fetched ? [] : [t('mods.not_fetched')])], locale)}>
                                    <Switch checked={on} disabled={!can || (!data.open && !one.on)} onChange={(next) => setTurned({ ...turned, [one.name]: next })} label={t(on ? 'on' : 'off')} />
                                    <Small onClick={() => setOpen(one)}>{t('mods.options')}</Small>
                                    {can && <Small onClick={() => setDrop(one)}>{t('mods.drop')}</Small>}
                                </Row>
                            );
                        })}
                    </ul>
                )}
                {data.collections.length > 0 && <Quiet>{t('mods.collections', { name: data.collections.join(', ') })}</Quiet>}
                {writes && <div><Past area='mods' list={data.before} state={data.state} said={(name, value) => (value === undefined ? name.replace(/\.(enabled|configuration_options)/, '') : value === 'true' || value === 'on' ? t('on') : value === 'false' ? t('off') : value)} /></div>}
            </Card>
            {can && data.open && (
                <Card title={t('mods.add')}>
                    <Quiet>{t('mods.add_about')}</Quiet>
                    <form className='dstar-line' onSubmit={(event) => { event.preventDefault(); if (typed.trim()) find.mutate(); }}>
                        <Line id='dstar-mod' label={t('mods.typed')}><Input id='dstar-mod' dir='ltr' maxLength={500} placeholder='378160973' value={typed} onChange={(event) => setTyped(event.target.value)} /></Line>
                        <Small type='submit' disabled={!typed.trim() || find.isPending}>{t('mods.find')}</Small>
                    </form>
                    {!!find.error && <Wrong error={find.error} />}
                </Card>
            )}
            {changed.length > 0 && (
                <div className='dstar-save'>
                    <span>{t('settings.changed', { count: changed.length })}</span>
                    <Button isSecondary color='grey' className='dstar-text' onClick={() => setTurned({})}>{t('discard')}</Button>
                    <Button onClick={() => setReview(true)}>{t('save')}</Button>
                </div>
            )}
            <Change open={review} title={t('mods.ask')} go={t('save')} state={data.state} later run={(api, how) => api.send('post', 'mods', { ...how, mark: data.mark, on: Object.fromEntries(changed.map((one) => [one.name, turned[one.name]])) })} onClose={() => setReview(false)} onDone={() => setTurned({})}>
                <ul className='dstar-list dstar-scroll'>{changed.map((one) => <li key={one.name}><span><Name>{title(one)}</Name></span><strong>{t(turned[one.name] ? 'on' : 'off')}</strong></li>)}</ul>
                <Quiet>{t('mods.alike')}</Quiet>
            </Change>
            <Change open={found !== null} title={t('mods.add')} go={t('mods.put')} state={fresh.length ? data.state : 'offline'} later run={(api, how) => (fresh.length ? api.send('post', 'mods', { ...how, mark: data.mark, add: fresh.map((one) => one.id) }) : Promise.reject({ response: { data: { stop: 'nothing' } } }))} onClose={() => setFound(null)} onDone={() => setTyped('')}>
                <ul className='dstar-list dstar-scroll'>
                    {found?.map((one) => <li key={one.id}><span><Name>{one.name}</Name></span><span className='dstar-was'>{t(there.has(one.id) ? 'mods.there' : !one.fits ? 'mods.other' : one.side === 'player' ? 'mods.player' : one.side === 'both' ? 'mods.both' : 'mods.server')}</span></li>)}
                </ul>
                <Quiet>{t('mods.put_about')}</Quiet>
            </Change>
            <Change open={drop !== null} title={t('mods.drop_ask')} go={t('mods.drop')} danger state={data.state} later run={(api, how) => api.send('post', 'mods', { ...how, mark: data.mark, drop: [drop!.name] })} onClose={() => setDrop(null)}>
                <p><Name>{drop ? title(drop) : ''}</Name></p>
                <Quiet>{t('mods.drop_about')}</Quiet>
            </Change>
            {open && <Options mod={open} data={data} can={can} onClose={() => setOpen(null)} />}
        </div>
    );
}

function Wrong({ error }: { error: unknown }) {
    const { problem } = useWords();
    return <p role='alert' className='dstar-wrong'>{problem(error)}</p>;
}

/** What a mod lets the server choose, as far as its file says it in plain values. */
function Options({ mod, data, can, onClose }: { mod: Mod; data: Data; can: boolean; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    const query = useQuery({ queryKey: api.key(`options:${mod.name}`), queryFn: () => api.get<ModOptions>('mods/options', { name: mod.name }), retry: false });
    const [values, setValues] = useState<Record<string, Value>>({});
    const rows = query.data?.options ?? [];
    const changed = rows.filter((one) => one.name in values && values[one.name] !== one.value);
    const title = mod.title ?? query.data?.title ?? mod.name;
    const body = !query.data ? <Pending error={query.error} again={query.refetch} /> : (
        <>
            {query.data.version && <Quiet>{t('mods.version', { version: query.data.version })}</Quiet>}
            {!query.data.here && <Quiet>{t('mods.later_here')}</Quiet>}
            {query.data.here && rows.length === 0 && <Quiet>{t(query.data.part ? 'mods.unread' : 'mods.no_options')}</Quiet>}
            {rows.length > 0 && query.data.part && <Quiet>{t('mods.part')}</Quiet>}
            {rows.map((one) => {
                const at = one.choices.findIndex((each) => each.data === (one.name in values ? values[one.name] : one.value));
                return (
                    <Line key={one.name} id={`dstar-m-${one.name}`} label={one.label} help={one.about ?? undefined}>
                        {one.open ? <Select id={`dstar-m-${one.name}`} disabled={!can} value={String(at)} onChange={(next) => Number(next) >= 0 && setValues({ ...values, [one.name]: one.choices[Number(next)]!.data })} options={[...(at < 0 ? [{ value: '-1', label: one.value === null ? t('settings.none') : String(one.value) }] : []), ...one.choices.map((each, n) => ({ value: String(n), label: each.label }))]} /> : <Input id={`dstar-m-${one.name}`} dir='auto' disabled value={one.value === null ? '' : String(one.value)} />}
                    </Line>
                );
            })}
        </>
    );
    if (!can || !rows.some((one) => one.open)) return <Ask open title={title} go={t('job.close')} onClose={onClose} onGo={onClose}>{body}</Ask>;
    return <Change open title={title} go={t('save')} state={changed.length ? data.state : 'offline'} later run={(client, how) => (changed.length ? client.send('post', 'mods', { ...how, mark: data.mark, set: { [mod.name]: Object.fromEntries(changed.map((one) => [one.name, values[one.name]])) } }) : Promise.reject({ response: { data: { stop: 'nothing' } } }))} onClose={onClose}>{body}</Change>;
}
