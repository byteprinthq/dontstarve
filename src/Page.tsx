import { PageHeading, ServerContentBlock, Spinner, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, type ComponentType } from 'react';
import { useAddress } from './address';
import { Now } from './Changing';
import Credit from './Credit';
import { Mods } from './Mods';
import { Overview } from './Overview';
import { Players } from './Players';
import { Restarts } from './Restarts';
import { Settings } from './Settings';
import { useWords } from './words';
import { World } from './World';
import { Worlds } from './Worlds';

export type Go = (part: string, instead?: boolean) => void;

const parts: Record<string, ComponentType<{ go: Go }>> = { overview: Overview, settings: Settings, world: World, worlds: Worlds, players: Players, mods: Mods, restarts: Restarts };

export default function Page() {
    const { t, silent, dir } = useWords();
    const list = useServerPermission('file.read');
    const content = useServerPermission('file.read-content');
    const reads = list && content;
    const settings = useServerPermission('ext.dontstarve.settings');
    const players = useServerPermission('ext.dontstarve.players');
    const worlds = useServerPermission('ext.dontstarve.worlds');
    const mods = useServerPermission('ext.dontstarve.mods');
    const restart = useServerPermission('ext.dontstarve.restart');
    const open = ['overview', reads && settings && 'settings', reads && worlds && 'world', reads && worlds && 'worlds', players && 'players', reads && mods && 'mods', restart && 'restarts'].filter((one) => typeof one === 'string');
    const [chosen, go] = useAddress();
    const part = open.includes(chosen) ? chosen : 'overview';
    const Part = parts[part]!;
    // On a phone the tabs scroll sideways.
    useEffect(() => {
        document.getElementById(`dstar-tab-${part}`)?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }, [part, silent]);

    // On a slow panel the words take a while. The sign says that something comes.
    if (silent) return <div className='dstar-waiting'><Spinner /></div>;

    return (
        <ServerContentBlock title={t('title')}>
            <div dir={dir} className='dstar-page'>
                <PageHeading title={t('title')} description={t('about')} />
                <div role='tablist' data-game-parts aria-label={t('title')} className='dstar-tabs'>
                    {open.map((one, n) => (
                        <button
                            key={one}
                            type='button'
                            role='tab'
                            id={`dstar-tab-${one}`}
                            aria-selected={part === one}
                            aria-controls='dstar-part'
                            tabIndex={part === one ? 0 : -1}
                            className='dstar-tab'
                            onClick={() => go(one)}
                            onKeyDown={(event) => {
                                const right = getComputedStyle(event.currentTarget).direction === 'rtl' ? -1 : 1;
                                const step = event.key === 'ArrowRight' ? right : event.key === 'ArrowLeft' ? -right : 0;
                                if (!step) return;
                                const next = open[(n + step + open.length) % open.length]!;
                                go(next, true);
                                document.getElementById(`dstar-tab-${next}`)?.focus();
                            }}
                        >
                            {t(`tabs.${one}`)}
                        </button>
                    ))}
                </div>
                <Now />
                <div role='tabpanel' id='dstar-part' aria-labelledby={`dstar-tab-${part}`} key={part} className='dstar-part'>
                    <Part go={go} />
                </div>
            </div>
            <Credit />
        </ServerContentBlock>
    );
}
