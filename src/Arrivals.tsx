import { Button, toast } from '@pterodactyl/sdk';
import { useRef, useState, type ReactNode } from 'react';
import { upload, useApi, type Arrival } from './api';
import { Name, Quiet, Row } from './ui';
import { listed, ago, size, useWords } from './words';

/** Archives that wait in our folder, and the way to send one there. */
export function Arrivals({ list, folder, children }: { list: Arrival[]; folder: string; children: (one: Arrival) => ReactNode }) {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const input = useRef<HTMLInputElement>(null);
    const [percent, setPercent] = useState<number | null>(null);
    const [error, setError] = useState<unknown>(null);
    const send = async (file: File) => {
        setError(null);
        setPercent(0);
        try {
            if (!/\.zip$/i.test(file.name)) throw { response: { data: { stop: 'archive_kind' } } };
            await upload(api, file, setPercent);
            toast.success(t('arrivals.there'));
            await api.renew();
        } catch (problem) {
            setError(problem);
        }
        setPercent(null);
        if (input.current) input.current.value = '';
    };
    return (
        <>
            {list.length > 0 && <ul className='dstar-rows'>{list.map((one) => <Row key={one.name} title={<Name>{one.name}</Name>} about={listed([size(one.size, locale), ago(one.changed, locale)], locale)}>{children(one)}</Row>)}</ul>}
            <input ref={input} type='file' hidden accept='.zip' onChange={(event) => event.target.files?.[0] && void send(event.target.files[0])} />
            {percent === null ? <Button isSecondary color='grey' className='dstar-text' onClick={() => input.current?.click()}>{t('arrivals.upload')}</Button> : <div className='dstar-moving'><Quiet>{t('arrivals.sending', { percent })}</Quiet><progress max={100} value={percent} aria-label={t('arrivals.upload')} /></div>}
            {!!error && <p role='alert' className='dstar-wrong'>{problem(error)}</p>}
            <Quiet>{t('arrivals.sftp', { folder })}</Quiet>
        </>
    );
}
