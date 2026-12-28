import { Button, Card, Input, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Worlds as Data } from './api';
import { Arrivals } from './Arrivals';
import { Change, ladder, Lead } from './Changing';
import { Ask, Line, Name, Pending, Picks, Quiet, Row, Small } from './ui';
import { ago, exactly, listed, size, useWords } from './words';

type Doing = { what: 'copy' } | { what: 'back' | 'forget'; copy: string; of: string[]; at: string } | { what: 'fresh' | 'rollback' } | { what: 'take' | 'gone'; file: string };

export function Worlds() {
    const { t, locale, problem } = useWords();
    const writes = [useServerPermission('file.create'), useServerPermission('file.update'), useServerPermission('file.delete'), useServerPermission('file.archive')].every(Boolean);
    const speaks = useServerPermission('control.console');
    const query = useRead<Data>('worlds', 'worlds');
    const [doing, setDoing] = useState<Doing | null>(null);
    const [count, setCount] = useState('1');
    const [copy, setCopy] = useState(true);
    const [lead, setLead] = useState(1);
    const [way, setWay] = useState<'console' | 'off'>('console');
    const link = useChange<{ url: string }, string>((api, id) => api.get('worlds/link', { copy: id }), (data) => { location.href = data.url; });
    const close = () => { game.reset(); small.reset(); setDoing(null); };
    // What the running game does itself needs no restart, only a word to the players.
    const game = useChange((api) => (doing!.what === 'rollback' ? api.send('post', 'worlds/rollback', { count: Number(count), copy: copy && writes, minutes: ladder(lead) }) : api.send('post', 'worlds/fresh', { console: true, minutes: ladder(lead) })), () => { toast.success(t('restart.begun')); setDoing(null); });
    const small = useChange((api) => (doing!.what === 'forget' ? api.send('post', 'worlds/forget', { copy: doing!.what === 'forget' ? doing!.copy : '' }) : api.send('post', `worlds/${doing!.what}`, { file: 'file' in doing! ? doing!.file : '' })), () => { toast.success(t(doing?.what === 'take' ? 'restart.begun' : 'worlds.gone')); setDoing(null); });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const inside = running && data.leads && speaks;
    const console = doing?.what === 'rollback' || (doing?.what === 'fresh' && inside && (data.joined || way === 'console'));
    const good = /^\d+$/.test(count) && Number(count) >= 1 && Number(count) <= data.most_back;
    const points = data.worlds[0]?.points ?? [];
    const fresh = data.joined ? inside : writes && (data.worlds.length > 0 || inside);
    return (
        <div className='dstar-stack'>
            <Card title={t('worlds.now')}>
                <Quiet>{t('worlds.now_about')}</Quiet>
                {data.worlds.length === 0 ? <Quiet>{t('worlds.none')}</Quiet> : (
                    <ul className='dstar-rows'>
                        {data.worlds.map((one) => <Row key={one.shard} tone={data.here.includes(one.shard) && running ? 'good' : 'off'} title={<Name>{one.shard}</Name>} about={listed([size(one.size, locale), ...(one.changed ? [t('worlds.saved', { time: ago(one.changed, locale) })] : []), ...(one.points.length ? [t('worlds.points', { count: one.points.length })] : [])], locale)} />)}
                    </ul>
                )}
                {data.joined && <Quiet>{t('worlds.half')}</Quiet>}
                {data.joined && !data.leads && <Quiet>{t('checks.not_main')}</Quiet>}
                <div className='dstar-row'>
                    {writes && data.worlds.length > 0 && <Button isSecondary color='grey' className='dstar-text' onClick={() => setDoing({ what: 'copy' })}>{t('worlds.copy')}</Button>}
                    {inside && <Button isSecondary color='grey' className='dstar-text' onClick={() => setDoing({ what: 'rollback' })}>{t('worlds.rollback')}</Button>}
                    {fresh && <Button isSecondary color='grey' className='dstar-text' onClick={() => { setWay(inside ? 'console' : 'off'); setDoing({ what: 'fresh' }); }}>{t('worlds.fresh')}</Button>}
                </div>
                {!running && data.leads && <Quiet>{t('worlds.rollback_off')}</Quiet>}
            </Card>

            <Card title={t('worlds.copies')}>
                <Quiet>{t('worlds.copies_about')}{data.most > 0 && ` ${t('worlds.most', { count: data.most })}`}</Quiet>
                {data.copies.length === 0 ? <Quiet>{t('worlds.copies_none')}</Quiet> : (
                    <ul className='dstar-rows'>
                        {data.copies.map((one) => (
                            <Row key={one.id} title={<><Name>{listed(one.of, locale)}</Name><span className='dstar-tag'>{exactly(one.at, locale)}</span></>} about={listed([t(`worlds.why_${one.why}`), size(one.size, locale), ...(one.by ? [one.by] : [])], locale)}>
                                {writes && <Small onClick={() => setDoing({ what: 'back', copy: one.id, of: one.of, at: one.at })}>{t('worlds.back')}</Small>}
                                {one.packed && <Small onClick={() => link.mutate(one.id)}>{t('worlds.download')}</Small>}
                                {writes && <Small onClick={() => setDoing({ what: 'forget', copy: one.id, of: one.of, at: one.at })}>{t('delete')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {!!link.error && <p role='alert' className='dstar-wrong'>{problem(link.error)}</p>}
            </Card>

            {writes && (
                <Card title={t('worlds.bring')}>
                    <Quiet>{t('worlds.bring_about')}</Quiet>
                    <Arrivals list={data.arrivals} folder={data.folder}>
                        {(one) => (
                            <>
                                <Small onClick={() => setDoing({ what: 'take', file: one.name })}>{t('worlds.take')}</Small>
                                <Small onClick={() => setDoing({ what: 'gone', file: one.name })}>{t('delete')}</Small>
                            </>
                        )}
                    </Arrivals>
                </Card>
            )}

            <Change
                open={!!doing && !console && ['copy', 'back', 'fresh'].includes(doing.what)}
                title={doing ? t(`worlds.${doing.what}_ask`) : ''}
                go={doing ? t(`worlds.${doing.what}`) : ''}
                danger={doing?.what === 'fresh'}
                state={data.state}
                later={doing?.what === 'copy'}
                other={doing?.what === 'copy' ? { label: t('worlds.running'), about: t('worlds.running_about') } : undefined}
                run={(api, how) => (doing!.what === 'back' ? api.send('post', 'worlds/back', { ...how, copy: doing!.copy }) : api.send('post', `worlds/${doing!.what}`, how))}
                onClose={close}
            >
                {doing?.what === 'back' ? <p>{t('worlds.back_about', { time: exactly(doing.at, locale) })}</p> : doing && <p>{t(`worlds.${doing.what}_about`)}</p>}
                {doing?.what === 'back' && data.joined && <p className='dstar-wrong'>{t('worlds.half')}</p>}
                {doing?.what === 'fresh' && inside && <Picks label={t('worlds.way')} value={way} onChange={setWay} options={[{ value: 'console', label: t('worlds.way_console') }, { value: 'off', label: t('worlds.way_off') }]} />}
            </Change>
            <Ask open={!!doing && console} danger title={doing ? t(`worlds.${doing.what}_ask`) : ''} go={doing ? t(`worlds.${doing.what}`) : ''} pending={game.isPending} error={game.error} disabled={doing?.what === 'rollback' && !good} onClose={close} onGo={() => game.mutate()}>
                {doing?.what === 'fresh' && !data.joined && writes && <Picks label={t('worlds.way')} value={way} onChange={setWay} options={[{ value: 'console', label: t('worlds.way_console') }, { value: 'off', label: t('worlds.way_off') }]} />}
                {doing?.what === 'fresh' && <p>{t('worlds.fresh_console')}</p>}
                {doing?.what === 'rollback' && (
                    <>
                        <p>{t('worlds.rollback_about')}</p>
                        <Line id='dstar-days' label={t('worlds.days')} help={t('settings.range', { min: 1, max: data.most_back })}><Input id='dstar-days' type='number' dir='ltr' min={1} max={data.most_back} value={count} onChange={(event) => setCount(event.target.value)} /></Line>
                        {good && points[Number(count) - 1] && <Quiet>{t('worlds.point', { time: exactly(points[Number(count) - 1]!, locale) })}</Quiet>}
                        {writes && <Switch checked={copy} onChange={setCopy} label={t('worlds.copy_first')} />}
                    </>
                )}
                {data.joined && <Quiet>{t('worlds.half')}</Quiet>}
                <Lead id='dstar-world-lead' value={lead} onChange={setLead} />
            </Ask>
            <Ask open={!!doing && ['forget', 'take', 'gone'].includes(doing.what)} danger={doing?.what !== 'take'} title={doing ? t(`worlds.${doing.what}_ask`) : ''} go={doing?.what === 'take' ? t('worlds.take') : t('delete')} pending={small.isPending} error={small.error} onClose={close} onGo={() => small.mutate()}>
                {doing && ('file' in doing ? <p><Name>{doing.file}</Name></p> : 'at' in doing && <p>{exactly(doing.at, locale)}</p>)}
                {doing?.what === 'take' && <Quiet>{t('worlds.take_about')}</Quiet>}
            </Ask>
        </div>
    );
}
