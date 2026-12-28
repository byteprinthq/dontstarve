import { http, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { answered, once } from './here';

export type Value = string | number | boolean | null;
export interface Job {
    id: number;
    kind: string;
    status: 'waiting' | 'running' | 'done' | 'failed' | 'cancelled';
    step: string;
    note: string | null;
    cancellable: boolean;
    at: string;
    zero: number | null;
    about: { name?: string; count?: number };
}
export interface Player {
    id: string;
    name: string;
    as: string;
    admin: boolean;
}
export interface Before {
    id: string;
    at: string;
}
export interface Overview {
    leads: boolean;
    state: string;
    reads: boolean;
    memory: { now: number; limit: number };
    up: number;
    job: Job | null;
    next: number | null;
    address: string | null;
    count: number | null;
    names: string[];
    day: number | null;
    season: string | null;
    left: number | null;
    phase: string | null;
    raw: string[];
    mode: 'both' | 'one' | 'script';
    name: string | null;
    most: number | null;
    worlds: { name: string; main: boolean; caves: boolean; state: string }[];
    others: number | null;
    problems: { word: string; level: 'bad' | 'note'; about: Record<string, string | number>; to: string | null }[];
}
export interface Row {
    id: string;
    key: string;
    shard: string | null;
    group: string;
    kind: 'switch' | 'choice' | 'whole' | 'text' | 'secret';
    value: Value;
    set: boolean;
    usual: Value;
    same: boolean;
    min: number | null;
    max: number | null;
    choices: string[];
    open: boolean;
    bound: boolean;
    shut: boolean;
}
export interface Sheet {
    state: string;
    rows: Row[];
    shards: string[];
    trouble: 'missing' | 'broken' | null;
    mark: string;
    token: { set: boolean; odd: boolean; before: Before[] } | null;
    before: Before[];
    folder: string;
}
export interface Option {
    id: string;
    group: string;
    value: string;
    choices: string[];
    usual: string;
    open: boolean;
    closed: boolean;
}
export interface World {
    shard: string;
    caves: boolean;
    main: boolean;
    file: string;
    trouble: string | null;
    mark: string;
    rows: Option[];
}
export interface WorldPage {
    state: string;
    worlds: World[];
    folder: string;
    before: Before[];
}
/** One difference between now and an earlier state. Null: only named, never shown. */
export interface Change {
    file: string;
    name: string;
    from: string | null;
    to: string | null;
}
export interface People {
    state: string;
    /** Whether the main world is the one that hears the console. */
    leads: boolean;
    speaks: boolean;
    reads: boolean;
    players: Player[] | null;
    raw: string[];
    admin: string[];
    white: string[];
    block: string[];
    names: Record<string, string>;
    slots: number | null;
    before: Before[];
}
export interface Answer {
    job: Job | null;
    answer?: string[];
    doubt?: boolean;
}
export interface Arrival {
    name: string;
    size: number;
    changed: string;
}
export interface Worlds {
    state: string;
    mode: 'both' | 'one' | 'script';
    /** The console reaches the main world. */
    leads: boolean;
    /** Another server runs the other worlds of this game. */
    joined: boolean;
    most_back: number;
    worlds: { shard: string; size: number; changed: string; points: string[] }[];
    here: string[];
    copies: { id: string; at: string; of: string[]; why: string; by: string | null; size: number; packed: boolean }[];
    arrivals: Arrival[];
    folder: string;
    most: number;
}
export interface Mod {
    name: string;
    id: string | null;
    title: string | null;
    on: boolean;
    alike: boolean;
    side: 'both' | 'server' | 'player' | null;
    known: boolean;
    fits: boolean;
    updated: number | null;
    fetched: boolean;
    here: boolean;
}
export interface Mods {
    state: string;
    open: boolean;
    mods: Mod[];
    collections: string[];
    trouble: string[];
    mark: string;
    worlds: number;
    before: Before[];
}
export interface ModOptions {
    title: string | null;
    version: string | null;
    both: boolean | null;
    here: boolean;
    part: boolean;
    options: { name: string; label: string; about: string | null; value: Value; usual: Value; choices: { label: string; data: Value }[]; open: boolean }[];
}
export interface Restart {
    on: boolean;
    times: string[];
    days: number[];
    zone: string;
    minutes: number[];
    message: string;
    copy: boolean;
}
export interface Plan {
    state: string;
    restart: Restart | null;
    next: number | null;
    note: string | null;
    done: Job[];
}

/** The word a refusal of ours carries. */
export const stopOf = (error: unknown) => (error as { response?: { data?: { stop?: string } } } | null)?.response?.data?.stop;
export const aboutOf = (error: unknown) => (error as { response?: { data?: { about?: Record<string, string | number> } } } | null)?.response?.data?.about ?? {};

export function useApi() {
    const server = useCurrentServerRequired();
    const uuid = server.attributes.uuid;
    const base = `/api/client/servers/${uuid}/extensions/dontstarve`;
    const client = useQueryClient();
    const key = (name: string) => ['dontstarve', uuid, name];
    return {
        uuid,
        key,
        client,
        /** Everything on the page may be old after a change. The question whether the page is shown at all is not. */
        renew: () => client.invalidateQueries({ queryKey: ['dontstarve', uuid], predicate: (query) => query.queryKey[2] !== 'here' }),
        get: async <T>(path: string, params?: object) => answered<T>((await http.get<T>(`${base}/${path}`, { params, timeout: 60_000 })).data),
        send: async <T>(method: 'post' | 'put' | 'delete', path: string, data?: unknown) => answered<T>((await http.request<T>({ method, url: `${base}/${path}`, data, timeout: 120_000 })).data),
        power: (signal: 'start' | 'stop' | 'restart' | 'kill') => http.post(`/api/client/servers/${uuid}/power`, { signal }),
    };
}
export type Api = ReturnType<typeof useApi>;

/** A part of the page: asked once, again after a while or on request. */
export function useRead<T>(name: string, path: string, options: { every?: number | false; enabled?: boolean } = {}) {
    const api = useApi();
    return useQuery({ queryKey: api.key(name), queryFn: () => api.get<T>(path), staleTime: 8000, retry: false, refetchInterval: options.every ?? false, enabled: options.enabled ?? true });
}

export function useChange<T, V = void>(run: (api: Api, value: V) => Promise<T>, done?: (data: T, value: V) => void) {
    const api = useApi();
    const change = useMutation({
        mutationFn: (value: V) => run(api, value),
        onSettled: () => press.done(),
        onSuccess: (data, value) => {
            void api.renew();
            done?.(data, value);
        },
    });
    // The function of the mutation stays the same as long as the part of the page is there.
    const [press] = useState(() => once<V>((value) => change.mutate(value)));
    return { ...change, mutate: press.go };
}

/** Sends a file straight to the node, as the file manager of the panel does. */
export async function upload(api: Api, file: File, onPercent: (percent: number) => void) {
    const to = await api.send<{ url: string; folder: string; most: number }>('post', 'worlds/upload');
    if (to.most && file.size > to.most * 1_048_576) throw { response: { data: { stop: 'too_large', about: { most: to.most, folder: to.folder } } } };
    const body = new FormData();
    body.append('files', file, file.name);
    await new Promise<void>((resolve, reject) => {
        const fail = () => reject({ response: { data: { stop: 'upload' } } });
        const request = new XMLHttpRequest();
        request.upload.onprogress = (event) => event.lengthComputable && onPercent(Math.round((100 * event.loaded) / event.total));
        request.onload = () => (request.status < 300 ? resolve() : fail());
        request.onerror = fail;
        request.open('POST', `${to.url}&directory=${encodeURIComponent(to.folder)}`);
        request.send(body);
    });
}
