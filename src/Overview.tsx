import { Button, Card, Input, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Overview as Data } from './api';
import { Change } from './Changing';
import type { Go } from './Page';
import { Answered, Dot, Name, Pending, Quiet, Row } from './ui';
import { exactly, gigabytes, listed, span, useWords } from './words';

export function Say() {
    const { t, problem } = useWords();
    const [text, setText] = useState('');
    const say = useChange((api) => api.send('post', 'say', { text }), () => {
        setText('');
        toast.success(t('players.said'));
    });
    return (
        <form className='dstar-bar' onSubmit={(event) => { event.preventDefault(); if (text.trim()) say.mutate(); }}>
            <Input aria-label={t('players.say')} placeholder={t('players.say')} dir='auto' maxLength={200} value={text} onChange={(event) => setText(event.target.value)} />
            <Button type='submit' isSecondary color='grey' className='dstar-text' disabled={!text.trim()} isLoading={say.isPending}>{t('players.send')}</Button>
            {!!say.error && <p role='alert' className='dstar-wrong'>{problem(say.error)}</p>}
        </form>
    );
}

const tones: Record<string, 'good' | 'bad' | 'warn' | 'off'> = { runs: 'good', joined: 'good', alone: 'bad', starting: 'warn', stopping: 'warn' };

export function Overview({ go }: { go: Go }) {
    const { t, locale, problem } = useWords();
    const start = useServerPermission('control.start');
    const speaks = useServerPermission('control.console');
    const restarts = useServerPermission('ext.dontstarve.restart');
    const players = useServerPermission('ext.dontstarve.players');
    const query = useRead<Data>('overview', 'overview', { every: 15_000 });
    const [ask, setAsk] = useState(false);
    const power = useChange((api) => api.power('start'));
    const save = useChange((api) => api.send('post', 'save'), () => toast.success(t('overview.saved')));
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const { memory } = data;
    const off = data.state === 'offline';
    const none = t(running ? 'overview.not_asked' : off ? 'overview.off' : `state.${data.state}`);
    return (
        <div className='dstar-stack'>
            <dl className='dstar-facts'>
                <div>
                    <dt>{t('overview.server')}</dt>
                    <dd><Dot tone={running ? 'good' : data.state === 'offline' ? 'off' : 'warn'} />{t(`state.${data.state}`)}</dd>
                    <Quiet>{data.name ? <Name>{data.name}</Name> : t('overview.no_name')}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.players')}</dt>
                    <dd>{off ? '0' : data.count !== null ? t('overview.of', { count: data.count, most: data.most ?? '?' }) : t('overview.unknown')}</dd>
                    <Quiet>{data.names.length ? <Name>{listed(data.names.slice(0, 6), locale)}</Name> : data.count === 0 ? t('overview.nobody') : data.count === null ? none : ''}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.time')}</dt>
                    <dd>{data.day !== null ? t('overview.day', { count: data.day }) : t('overview.unknown')}</dd>
                    <Quiet>{data.phase ? t(`phase.${data.phase}`) : none}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.season')}</dt>
                    <dd>{data.season ? t(`season.${data.season}`) : t('overview.unknown')}</dd>
                    <Quiet>{data.season && data.left !== null ? t('overview.left', { count: data.left }) : none}</Quiet>
                </div>
            </dl>

            {data.worlds.length > 0 && (
                <Card title={t('overview.worlds')}>
                    <ul className='dstar-rows'>
                        {data.worlds.map((one) => (
                            <Row key={one.name} tone={tones[one.state] ?? 'off'} title={<><Name>{one.name}</Name><span className='dstar-tag'>{t(one.caves ? 'overview.caves' : 'overview.surface')}</span></>} about={t(`shard.${one.state}`)} />
                        ))}
                    </ul>
                    <Quiet>{t(`mode.${data.mode}`)}</Quiet>
                </Card>
            )}

            <Card title={t('overview.now')}>
                {!data.reads ? (
                    <Quiet>{t('overview.no_files')}</Quiet>
                ) : (
                    <ul className='dstar-rows'>
                        {!data.problems.some((one) => one.level === 'bad') && <li className='dstar-row'><Dot tone='good' /><div className='dstar-grow'>{t('overview.fine')}</div></li>}
                        {data.problems.map((one) => (
                            <li key={one.word} className='dstar-row'>
                                <Dot tone={one.level === 'bad' ? 'bad' : 'off'} />
                                <div className='dstar-grow'>{t(`checks.${one.word}`, one.about)}</div>
                                {one.to && <Button isSecondary color='grey' className='dstar-text' onClick={() => go(one.to!)}>{t('overview.look')}</Button>}
                            </li>
                        ))}
                        {data.next && <li className='dstar-row'><Dot tone='off' /><div className='dstar-grow'>{t('overview.next', { time: exactly(new Date(data.next * 1000).toISOString(), locale) })}</div></li>}
                    </ul>
                )}
                {running && data.count === null && <Answered label={t('answer.unread')} lines={data.raw} />}
            </Card>

            {((off && start) || (running && (restarts || (players && speaks && data.leads)))) && <Card title={t('overview.quick')}>
                <div className='dstar-row'>
                    {off && start && <Button isLoading={power.isPending} onClick={() => power.mutate()}>{t('overview.start')}</Button>}
                    {running && restarts && <Button isSecondary color='grey' className='dstar-text' onClick={() => setAsk(true)}>{t('overview.restart')}</Button>}
                    {running && restarts && speaks && data.leads && <Button isSecondary color='grey' className='dstar-text' isLoading={save.isPending} onClick={() => save.mutate()}>{t('overview.save')}</Button>}
                </div>
                {running && players && speaks && data.leads && <Say />}
                {!!(power.error ?? save.error) && <p role='alert' className='dstar-wrong'>{problem(power.error ?? save.error)}</p>}
            </Card>}

            <Card title={t('overview.about')}>
                <dl className='dstar-pairs'>
                    {data.address && <div><dt>{t('overview.address')}</dt><dd><bdi dir='ltr'>{data.address}</bdi></dd></div>}
                    <div><dt>{t('overview.memory')}</dt><dd><bdi>{gigabytes(running ? memory.now : 0, locale)}</bdi>{memory.limit > 0 && <Quiet>{t('overview.limit', { most: gigabytes(memory.limit, locale) })}</Quiet>}</dd></div>
                    {running && <div><dt>{t('overview.up')}</dt><dd>{span(data.up / 60, locale)}</dd></div>}
                </dl>
            </Card>
            <Change open={ask} title={t('overview.restart')} go={t('overview.restart')} state={data.state} run={(api, how) => api.send('post', 'restart', how)} onClose={() => setAsk(false)}>
                <p>{t('restart.about')}</p>
            </Change>
        </div>
    );
}
