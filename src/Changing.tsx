import { Button, Input, Select, toast, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useApi, useChange, useRead, type Api, type Before, type Change as Difference, type Job } from './api';
import { called } from './here';
import { Ask, Dot, Line, Name, Picks, Quiet, Small } from './ui';
import { exactly, listed, span, useWords } from './words';

export const LEADS = [0, 1, 5, 10, 15, 30, 60];
/** Ten minutes before means: said at ten, five and one. */
export const ladder = (lead: number) => [60, 30, 15, 10, 5, 1].filter((one) => one <= lead);

export function Lead({ id, value, onChange }: { id: string; value: number; onChange: (value: number) => void }) {
    const { t, locale } = useWords();
    return (
        <Line id={id} label={t('restart.lead')} help={t('restart.empty')}>
            <Select id={id} value={String(value)} onChange={(next) => onChange(Number(next))} options={LEADS.map((one) => ({ value: String(one), label: one ? t('restart.before', { time: span(one, locale) }) : t('restart.at_once') }))} />
        </Line>
    );
}

/** A change that needs the game to be off: with the server running, the person says how the restart goes, or lets it wait for the next start. */
export function Change<T>({ open, title, go, danger, state, later, other, run, onClose, onDone, children }: {
    open: boolean;
    title: string;
    go: string;
    danger?: boolean;
    state: string;
    /** The person may do it without a restart; `other` names what that means here. */
    later?: boolean;
    other?: { label: string; about: string };
    run: (api: Api, how: { later?: boolean; restart?: { minutes: number[]; message: string } }) => Promise<T>;
    onClose: () => void;
    onDone?: () => void;
    children?: ReactNode;
}) {
    const { t } = useWords();
    const stop = useServerPermission('control.stop');
    const start = useServerPermission('control.start');
    const power = stop && start;
    const running = state !== 'offline';
    const [how, setHow] = useState<'restart' | 'later'>('restart');
    const [lead, setLead] = useState(5);
    const [message, setMessage] = useState('');
    const way = later && !power ? 'later' : how;
    const send = useChange((api) => run(api, !running ? {} : way === 'later' && later ? { later: true } : { restart: { minutes: ladder(lead), message } }), () => {
        toast.success(t(!running ? 'saved' : way === 'later' && later && !other ? 'restart.waits' : 'restart.begun'));
        onDone?.();
        onClose();
    });
    const close = () => {
        send.reset();
        onClose();
    };
    return (
        <Ask open={open} title={title} go={go} danger={danger} pending={send.isPending} error={send.error} disabled={running && !power && !later} onClose={close} onGo={() => send.mutate()}>
            {children}
            {running && !power && !later && <Quiet>{t('restart.no_right')}</Quiet>}
            {running && later && power && <Picks label={t('restart.when')} value={way} onChange={setHow} options={[{ value: 'restart', label: t('restart.now') }, { value: 'later', label: other?.label ?? t('restart.next') }]} />}
            {running && way === 'later' && later && <Quiet>{other?.about ?? t('restart.next_about')}</Quiet>}
            {running && power && (way === 'restart' || !later) && (
                <>
                    <Lead id='dstar-lead' value={lead} onChange={setLead} />
                    {lead > 0 && (
                        <Line id='dstar-message' label={t('restart.message')} help={t('restart.message_about')}>
                            <Input id='dstar-message' dir='auto' maxLength={200} value={message} onChange={(event) => setMessage(event.target.value)} />
                        </Line>
                    )}
                </>
            )}
        </Ask>
    );
}

/** What is being done right now, above every tab, and how the last thing ended. */
export function Now() {
    const { t, locale } = useWords();
    const api = useApi();
    const [away, setAway] = useState<number | null>(null);
    const [, tick] = useState(0);
    const query = useRead<{ job: Job | null }>('now', 'now', { every: 4000 });
    const job = query.data?.job ?? null;
    const status = job && `${job.id}:${job.status}`;
    const before = useRef(status);
    useEffect(() => {
        // Something ended: what the tabs show is old.
        if (before.current && status !== before.current) void api.renew();
        before.current = status;
    });
    useEffect(() => {
        if (!job?.zero) return;
        const timer = setInterval(() => tick((n) => n + 1), 1000);
        return () => clearInterval(timer);
    }, [job?.zero]);
    const cancel = useChange((api) => api.send('delete', `jobs/${job!.id}`), () => toast.success(t('job.called_off')));
    const { problem } = useWords();
    if (!job || job.id === away || (job.status === 'cancelled') || (job.status === 'done' && !job.note)) return null;
    const left = job.zero ? Math.max(0, job.zero - Math.floor(Date.now() / 1000)) : null;
    const running = job.status === 'running';
    return (
        <div role='status' className='dstar-now'>
            <Dot tone={running ? 'warn' : job.status === 'failed' ? 'bad' : 'good'} />
            <div className='dstar-grow'>
                <div className='dstar-title'>{t(`job.${job.kind}`)}{job.about.name && <span className='dstar-tag'><Name>{job.kind === 'settings' ? listed(called(t, job.about.name), locale) : job.kind === 'past' ? t(`past.${job.about.name}`) : job.about.name}</Name></span>}</div>
                <Quiet>
                    {running ? (left !== null ? t('job.in', { time: `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}` }) : t(`job.step_${job.step}`)) : job.status === 'failed' ? t(`stops.${job.note ?? 'trouble'}`) : ''}
                    {job.status === 'done' && job.note && t(`stops.${job.note}`)}
                </Quiet>
                {!!cancel.error && <p role='alert' className='dstar-wrong'>{problem(cancel.error)}</p>}
            </div>
            {running && job.cancellable && <Button isSecondary color='grey' className='dstar-text' isLoading={cancel.isPending} onClick={() => cancel.mutate()}>{t('job.call_off')}</Button>}
            {!running && <Button isSecondary color='grey' className='dstar-text' onClick={() => setAway(job.id)}>{t('job.close')}</Button>}
        </div>
    );
}

/** The states before the last changes: look what would be different, then put one back. */
export function Past({ area, list, state, later = true, said }: {
    area: string;
    list: Before[];
    state: string;
    later?: boolean;
    /** How the page calls a name or a value of these files. */
    said?: (name: string, value?: string) => string;
}) {
    const { t, locale, dir } = useWords();
    const [open, setOpen] = useState(false);
    const [back, setBack] = useState<(Before & { changes: Difference[] }) | null>(null);
    const look = useChange<{ changes: Difference[] }, Before>((api, one) => api.send('post', 'past', { area, id: one.id, look: true }), (data, one) => {
        setOpen(false);
        setBack({ ...one, ...data });
    });
    const word = said ?? ((name: string, value?: string) => value ?? name);
    const value = (one: Difference, which: string | null) => (which === null ? t('settings.hidden') : which === '' ? t('settings.none') : word(one.name, which));
    if (list.length === 0) return null;
    return (
        <>
            <Small onClick={() => { look.reset(); setOpen(true); }}>{t('settings.back')}</Small>
            <Ask open={open} title={t('settings.back')} go={t('job.close')} pending={look.isPending} error={look.error} onClose={() => setOpen(false)} onGo={() => setOpen(false)}>
                <Quiet>{t('settings.back_about')}</Quiet>
                <ul className='dstar-list dstar-scroll'>
                    {list.slice(0, 30).map((one) => <li key={one.id}><span>{exactly(one.at, locale)}</span><Small onClick={() => look.mutate(one)}>{t('settings.compare')}</Small></li>)}
                </ul>
            </Ask>
            <Change open={back !== null} title={t('settings.back')} go={t('settings.back_go')} state={state} later={later} run={(api, how) => api.send('post', 'past', { ...how, area, id: back!.id })} onClose={() => setBack(null)}>
                <p>{t('settings.back_to', { time: back ? exactly(back.at, locale) : '' })}</p>
                {back?.changes.length === 0 ? <Quiet>{t('settings.already')}</Quiet> : (
                    <ul className='dstar-list dstar-scroll' dir={dir}>
                        {back?.changes.map((one) => (
                            <li key={`${one.file}/${one.name}`}>
                                <span><bdi>{one.name ? word(one.name) : one.file}</bdi>{one.name && <span className='dstar-tag'><bdi dir='ltr'>{one.file}</bdi></span>}</span>
                                <strong><Name>{one.name || area === 'token' ? value(one, one.to) : t('settings.whole')}</Name></strong>
                                {one.name && one.from !== null && <span className='dstar-was'>{t('settings.was', { value: value(one, one.from) })}</span>}
                            </li>
                        ))}
                    </ul>
                )}
            </Change>
        </>
    );
}
