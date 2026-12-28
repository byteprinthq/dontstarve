import { Alert, Button, Card, Input, Select, useNavigationBlocker, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { sure } from './address';
import { useRead, type Option, type World as One, type WorldPage } from './api';
import { Change, Past } from './Changing';
import { Dot, Name, Pending, Picks, Quiet, Small } from './ui';
import { useWords } from './words';

const GROUPS = ['preset', 'set.global', 'set.survivors', 'set.misc', 'set.giants', 'set.monsters', 'set.animals', 'set.resources', 'set.events', 'set.moon', 'gen.map', 'gen.resources', 'gen.animals', 'gen.monsters', 'other'];

export function useOptions() {
    const { t } = useWords();
    const word = (key: string) => { const found = t(key); return found === key ? '' : found; };
    // "pigs_setting" and "pigs" are the same animals. What has no word shows the game's own name, only without its underscores.
    const base = (id: string) => id.replace(/_(setting|regrowth|portalrate|cave)$/, '');
    const plain = (id: string) => { const name = base(id).replace(/_/g, ' '); return name.charAt(0).toUpperCase() + name.slice(1); };
    return {
        name: (id: string) => word(`opt.${id}`) || word(`opt.${base(id)}`) || plain(id),
        help: (id: string) => word(`opt_help.${id}`),
        pick: (value: string) => (value === '' ? t('world.preset') : word(`pick.${value.replace(/^ocean_/, '').replace(/[| ]/g, '_')}`) || value),
    };
}

function Form({ world, data }: { world: One; data: WorldPage }) {
    const { t, dir } = useWords();
    const { name, help, pick } = useOptions();
    const writes = useServerPermission('file.update');
    const [values, setValues] = useState<Record<string, string>>({});
    const [search, setSearch] = useState('');
    const [only, setOnly] = useState(false);
    const [closed, setClosed] = useState<string[]>(GROUPS.slice(3));
    const [review, setReview] = useState(false);
    const now = (row: Option) => values[row.id] ?? row.value;
    const changed = world.rows.filter((row) => now(row) !== row.value);
    useNavigationBlocker(() => changed.length > 0, { confirm: sure(t('leave_page')) });
    const wanted = search.trim().toLocaleLowerCase();
    const shown = world.rows.filter((row) => (!only || row.value !== '' || row.id in values) && (!wanted || `${name(row.id)} ${row.id}`.toLocaleLowerCase().includes(wanted)));
    if (world.trouble) return <Alert type='warning'>{t('checks.lua_world', { name: `${world.shard}/${world.trouble}` })}</Alert>;
    return (
        <>
            <Quiet>{t(world.main ? 'world.about' : 'world.about_beside')}</Quiet>
            <div className='dstar-bar'>
                <Input type='search' aria-label={t('world.search')} placeholder={t('world.search')} value={search} onChange={(event) => setSearch(event.target.value)} />
                <Small aria-pressed={only} onClick={() => setOnly(!only)}>{t('world.only')}</Small>
                {writes && <Past area='world' list={data.before} state={data.state} said={(key, value) => (value === undefined ? name(key.replace(/^overrides\./, '')) : pick(value))} />}
            </div>
            {shown.length === 0 && <Quiet>{t('settings.nothing')}</Quiet>}
            {GROUPS.filter((group) => shown.some((row) => row.group === group)).map((group) => {
                const open = !!wanted || only || !closed.includes(group);
                const rows = shown.filter((row) => row.group === group);
                const word = group.replace('.', '_');
                return (
                    <section key={group} className='dstar-group'>
                        <h3>
                            <button type='button' aria-expanded={open} aria-controls={`dstar-world-${word}`} onClick={() => setClosed(closed.includes(group) ? closed.filter((one) => one !== group) : [...closed, group])}>
                                <span>{t(`worlds_group.${word}`)}</span>
                                <span className='dstar-tag'>{t('settings.count', { count: rows.length })}</span>
                            </button>
                        </h3>
                        {open && (
                            <div id={`dstar-world-${word}`} className='dstar-fields'>
                                {group.startsWith('gen') && <Quiet>{t('world.only_new')}</Quiet>}
                                {group === 'other' && <Quiet>{t('world.other')}</Quiet>}
                                {rows.map((row) => (
                                    <div key={row.id} className='dstar-field'>
                                        <div className='dstar-about'>
                                            <label id={`dstar-o-${row.id}-label`} htmlFor={`dstar-o-${row.id}`}>{changed.includes(row) && <Dot tone='warn' />}<bdi>{name(row.id)}</bdi></label>
                                            {help(row.id) && <Quiet>{help(row.id)}</Quiet>}
                                            {row.closed && <Quiet>{t('world.closed')}</Quiet>}
                                        </div>
                                        <div className='dstar-control'>
                                            {row.open ? (
                                                <Select id={`dstar-o-${row.id}`} disabled={!writes} value={now(row)} onChange={(value) => setValues((old) => ({ ...old, [row.id]: String(value) }))} options={['', ...row.choices].map((one) => ({ value: one, label: pick(one) }))} />
                                            ) : <Input id={`dstar-o-${row.id}`} dir='auto' disabled value={row.closed ? '' : pick(row.value)} />}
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
                    <Button onClick={() => setReview(true)}>{t('review')}</Button>
                </div>
            )}
            <Change open={review} title={t('settings.ask')} go={t('save')} state={data.state} later run={(api, how) => api.send('post', 'world', { ...how, shard: world.shard, mark: world.mark, values: Object.fromEntries(changed.map((row) => [row.id, now(row)])) })} onClose={() => setReview(false)} onDone={() => setValues({})}>
                <ul className='dstar-list dstar-scroll' dir={dir}>
                    {changed.map((row) => <li key={row.id}><span><bdi>{name(row.id)}</bdi></span><strong>{pick(now(row))}</strong><span className='dstar-was'>{t('settings.was', { value: pick(row.value) })}</span></li>)}
                </ul>
                {changed.some((row) => row.group.startsWith('gen') || row.id === 'worldgen_preset') && <Quiet>{t('world.only_new')}</Quiet>}
            </Change>
        </>
    );
}

export function World() {
    const { t } = useWords();
    const query = useRead<WorldPage>('world', 'world');
    const [chosen, setChosen] = useState('');
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const world = data.worlds.find((one) => one.shard === chosen) ?? data.worlds[0];
    if (!world) return <Card title={t('tabs.world')}><Quiet>{t('world.none')}</Quiet><Quiet>{t('settings.expected', { folder: data.folder })}</Quiet></Card>;
    return (
        <div className='dstar-stack'>
            {data.worlds.length > 1 && <Picks label={t('world.which')} value={world.shard} onChange={setChosen} options={data.worlds.map((one) => ({ value: one.shard, label: `${one.shard} (${t(one.caves ? 'overview.caves' : 'overview.surface')})` }))} />}
            <Form key={world.shard} world={world} data={data} />
            <Quiet>{t('world.file')} <Name>{`${world.shard}/${world.file}`}</Name></Quiet>
        </div>
    );
}
