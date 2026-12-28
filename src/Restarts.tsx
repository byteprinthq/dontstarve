import { Button, Card, Input, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Plan as Data } from './api';
import { ladder, Lead, LEADS } from './Changing';
import { mark } from './mark';
import { Line, Pending, Quiet, Row, Small } from './ui';
import { ago, exactly, listed, useWords } from './words';

export function Restarts() {
    const { t } = useWords();
    const query = useRead<Data>('plan', 'plan', { every: 60_000 });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    return (
        <div className='dstar-stack'>
            <Planned key={JSON.stringify(data.restart)} data={data} />
            <Done data={data} />
        </div>
    );
}

function Planned({ data }: { data: Data }) {
    const { t, locale, problem } = useWords();
    const copies = useServerPermission('ext.dontstarve.worlds');
    const files = useServerPermission('file.update');
    const old = data.restart;
    const [on, setOn] = useState(old?.on ?? false);
    const [times, setTimes] = useState(old?.times.length ? old.times : ['05:00']);
    const [days, setDays] = useState(old?.days.length ? old.days : [1, 2, 3, 4, 5, 6, 7]);
    const [lead, setLead] = useState(old ? Math.max(0, ...old.minutes) : 10);
    const [message, setMessage] = useState(old?.message ?? '');
    const [copy, setCopy] = useState(old?.copy ?? false);
    const mine = Intl.DateTimeFormat().resolvedOptions().timeZone;
    // Somebody elsewhere set it: their times stay in their zone.
    const zone = old?.on && old.zone ? old.zone : mine;
    const save = useChange((api) => api.send('put', 'plan/restart', { on, times: [...new Set(times.filter(Boolean))], days, zone, minutes: ladder(lead), message, copy }), () => toast.success(t('saved')));
    // The first of January 2024 was a Monday.
    const weekday = (n: number) => new Intl.DateTimeFormat(locale, { weekday: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, 0, n)));
    return (
        <Card title={t('plan.title')}>
            {data.note && <p role='alert' className='dstar-wrong'>{t(`stops.${data.note}`)}</p>}
            {data.next && <p>{t('overview.next', { time: exactly(new Date(data.next * 1000).toISOString(), locale) })}</p>}
            <div ref={mark} className='dstar-ask'>
                <Switch checked={on} onChange={setOn} label={t('plan.on')} />
                {on && (
                    <>
                        <div className='dstar-line'>
                            <span className='dstar-title'>{t('plan.times')}</span>
                            <div className='dstar-row'>
                                {times.map((time, n) => (
                                    <span key={n} className='dstar-time'>
                                        <Input type='time' dir='ltr' aria-label={t('plan.time')} value={time} onChange={(event) => setTimes(times.map((one, at) => (at === n ? event.target.value : one)))} />
                                        {times.length > 1 && <Small onClick={() => setTimes(times.filter((_, at) => at !== n))}>{t('plan.remove')}</Small>}
                                    </span>
                                ))}
                                {times.length < 12 && <Small onClick={() => setTimes([...times, '17:00'])}>{t('plan.add')}</Small>}
                            </div>
                            <Quiet>{t('plan.zone', { zone })}</Quiet>
                        </div>
                        <div className='dstar-picks' role='group' aria-label={t('plan.days')}>
                            {[1, 2, 3, 4, 5, 6, 7].map((n) => <button key={n} type='button' aria-pressed={days.includes(n)} onClick={() => setDays(days.includes(n) ? days.filter((one) => one !== n) : [...days, n])}>{weekday(n)}</button>)}
                        </div>
                        <Lead id='dstar-plan-lead' value={LEADS.includes(lead) ? lead : 10} onChange={setLead} />
                        {lead > 0 && <Line id='dstar-plan-message' label={t('restart.message')} help={t('restart.message_about')}><Input id='dstar-plan-message' dir='auto' maxLength={200} value={message} onChange={(event) => setMessage(event.target.value)} /></Line>}
                        {copies && files && <Switch checked={copy} onChange={setCopy} label={t('plan.copy')} />}
                    </>
                )}
                {(on || old?.on) && <Button disabled={on && (days.length === 0 || times.every((one) => !one))} isLoading={save.isPending} onClick={() => save.mutate()}>{t('save')}</Button>}
                {!!save.error && <p role='alert' className='dstar-wrong'>{problem(save.error)}</p>}
            </div>
        </Card>
    );
}

function Done({ data }: { data: Data }) {
    const { t, locale } = useWords();
    if (data.done.length === 0) return null;
    return (
        <Card title={t('done.title')}>
            <ul className='dstar-rows'>
                {data.done.map((job) => <Row key={job.id} tone={job.status === 'done' ? 'good' : job.status === 'failed' ? 'bad' : 'off'} title={t(`job.${job.kind}`)} about={listed([ago(job.at, locale), t(`done.${job.status}`), ...(job.status === 'failed' && job.note ? [t(`stops.${job.note}`)] : [])], locale)} />)}
            </ul>
        </Card>
    );
}
