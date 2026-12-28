import { Button, Card, Input, Select, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Answer, type People } from './api';
import { Change, Past } from './Changing';
import { Say } from './Overview';
import { Answered, Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { listed, useWords } from './words';

type Act = 'kick' | 'ban' | 'unban' | 'keep' | 'unkeep' | 'admin' | 'unadmin';
type Doing = { act: Act; id: string; name: string; there: boolean };
const ID = /^(?:KU_[A-Za-z0-9_-]{4,40}|OU_\d{4,30})$/;
const LENGTHS = ['hour', 'day', 'week', 'month', 'ever'];

export function Players() {
    const { t, locale } = useWords();
    const admins = useServerPermission('ext.dontstarve.admins');
    const writes = useServerPermission('file.update');
    const query = useRead<People>('players', 'players', { every: 30_000 });
    const [doing, setDoing] = useState<Doing | null>(null);
    const [length, setLength] = useState('ever');
    const [typed, setTyped] = useState('');
    const [said, setSaid] = useState<Answer | null>(null);
    const act = useChange((api) => api.send<Answer>('post', 'players', { act: doing!.act, id: doing!.id, name: doing!.name, ...(doing!.act === 'ban' ? { length } : {}) }), (data) => {
        setSaid(data.answer?.length ? data : null);
        toast.success(t(data.doubt ? 'answer.look' : 'answer.sent'));
        setDoing(null);
    });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const here = new Set(data.players?.map((one) => one.id));
    const ask = (what: Act, id: string, name = '') => { act.reset(); setLength('ever'); setDoing({ act: what, id, name: name || data.names[id] || '', there: running && data.leads && here.has(id) }); };
    const id = typed.trim();
    const good = ID.test(id);
    // Somebody who is there is kicked and banned by the game itself. Everything else is a line in a file.
    const console = doing?.act === 'kick' || (doing?.act === 'ban' && doing.there);
    const before = Object.entries(data.names).filter(([one]) => !here.has(one)).slice(0, 100);
    const list = (which: 'admin' | 'white' | 'block', undo: Act, can: boolean) => data[which].length === 0 ? <Quiet>{t('players.none_listed')}</Quiet> : (
        <ul className='dstar-rows'>
            {data[which].map((one) => <Row key={one} title={data.names[one] ? <Name>{data.names[one]}</Name> : <bdi dir='ltr'>{one}</bdi>} about={data.names[one] ? <bdi dir='ltr'>{one}</bdi> : undefined}>{can && <Small onClick={() => ask(undo, one)}>{t(`players.${undo}`)}</Small>}</Row>)}
        </ul>
    );
    return (
        <div className='dstar-stack'>
            {said && (
                <div className='dstar-now'>
                    <div className='dstar-grow'><Answered label={t('answer.title')} lines={said.answer ?? []} /></div>
                    <Button isSecondary color='grey' className='dstar-text' onClick={() => setSaid(null)}>{t('job.close')}</Button>
                </div>
            )}
            <Card title={t('players.here')}>
                {!running ? <Quiet>{t(data.state === 'offline' ? 'overview.off' : `state.${data.state}`)}</Quiet> : !data.speaks ? <Quiet>{t('players.no_console')}</Quiet> : data.players === null ? <><Quiet>{t('players.no_answer')}</Quiet><Answered label={t('answer.unread')} lines={data.raw} /></> : data.players.length === 0 ? <Quiet>{t('overview.nobody')}</Quiet> : (
                    <ul className='dstar-rows'>
                        {data.players.map((one) => (
                            <Row key={one.id} title={<><Name>{one.name || one.id}</Name>{one.admin && <span className='dstar-tag'>{t('players.is_admin')}</span>}</>} about={listed([one.as ? t('players.as', { name: one.as.charAt(0).toUpperCase() + one.as.slice(1) }) : t('players.choosing'), one.id], locale)}>
                                {admins && writes && data.reads && !data.admin.includes(one.id) && <Small onClick={() => ask('admin', one.id, one.name)}>{t('players.admin')}</Small>}
                                {data.leads && <Small onClick={() => ask('kick', one.id, one.name)}>{t('players.kick')}</Small>}
                                {data.leads && <Small onClick={() => ask('ban', one.id, one.name)}>{t('players.ban')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {running && data.speaks && (data.leads ? <Say /> : <Quiet>{t('checks.not_main')}</Quiet>)}
            </Card>

            {!data.reads ? <Quiet>{t('overview.no_files')}</Quiet> : (
                <>
                    {writes && (
                        <Card title={t('players.add')}>
                            <Quiet>{t('players.add_about')}</Quiet>
                            <Line id='dstar-account' label={t('players.account')} help={t('players.account_about')}>
                                <Input id='dstar-account' dir='ltr' maxLength={60} placeholder='KU_' value={typed} onChange={(event) => setTyped(event.target.value)} />
                            </Line>
                            <div className='dstar-row'>
                                {admins && <Small disabled={!good} onClick={() => ask('admin', id)}>{t('players.admin')}</Small>}
                                <Small disabled={!good} onClick={() => ask('keep', id)}>{t('players.keep')}</Small>
                                <Small disabled={!good} onClick={() => ask('ban', id)}>{t('players.ban')}</Small>
                                {admins && <Past area='people' list={data.before} state={data.state} later={false} said={(name, value) => (value === undefined ? data.names[name] ?? name : value === 'on' ? t('players.on_list') : value)} />}
                            </div>
                        </Card>
                    )}
                    <Card title={t('players.admins')}><Quiet>{t('players.admins_about')}</Quiet>{list('admin', 'unadmin', admins && writes)}</Card>
                    <Card title={t('players.kept')}><Quiet>{t('players.kept_about', { count: data.slots ?? 0 })}</Quiet>{list('white', 'unkeep', writes)}</Card>
                    <Card title={t('players.bans')}><Quiet>{t('players.bans_about')}</Quiet>{list('block', 'unban', writes)}</Card>
                    {before.length > 0 && (
                        <Card title={t('players.before')}>
                            <ul className='dstar-rows'>
                                {before.map(([one, name]) => (
                                    <Row key={one} title={<Name>{name}</Name>} about={<bdi dir='ltr'>{one}</bdi>}>
                                        {writes && !data.white.includes(one) && <Small onClick={() => ask('keep', one, name)}>{t('players.keep')}</Small>}
                                        {writes && !data.block.includes(one) && <Small onClick={() => ask('ban', one, name)}>{t('players.ban')}</Small>}
                                    </Row>
                                ))}
                            </ul>
                        </Card>
                    )}
                </>
            )}

            <Ask open={doing !== null && console} title={doing ? t(`players.${doing.act}_ask`, { name: doing.name || doing.id }) : ''} go={doing ? t(`players.${doing.act}`) : ''} danger pending={act.isPending} error={act.error} onClose={() => setDoing(null)} onGo={() => act.mutate()}>
                {doing && <Quiet>{t(`players.${doing.act}_about`)}</Quiet>}
                {doing?.act === 'ban' && <Line id='dstar-length' label={t('players.how_long')}><Select id='dstar-length' value={length} onChange={(value) => setLength(String(value))} options={LENGTHS.map((one) => ({ value: one, label: t(`players.length_${one}`) }))} /></Line>}
            </Ask>
            <Change open={doing !== null && !console} title={doing ? t(`players.${doing.act}_ask`, { name: doing.name || doing.id }) : ''} go={doing ? t(`players.${doing.act}`) : ''} danger={doing?.act === 'ban'} state={data.state} later={!!doing && !['ban', 'unban'].includes(doing.act)} run={(api, how) => api.send('post', 'players', { ...how, act: doing!.act, id: doing!.id, name: doing!.name, ...(doing!.act === 'ban' ? { length: 'ever' } : {}) })} onClose={() => setDoing(null)} onDone={() => setTyped('')}>
                {doing && <p>{t(doing.act === 'ban' ? 'players.ban_absent' : `players.${doing.act}_about`)}</p>}
            </Change>
        </div>
    );
}
