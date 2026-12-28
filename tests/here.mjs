// node tests/here.mjs: the question behind the menu entry, run with the real query library.
import { answered, called, hereQuery, once } from '../src/here.ts';

// Without a window the library takes this for a server and never asks on an interval.
globalThis.window = globalThis;
const { QueryClient, QueryObserver } = await import('../../node_modules/@tanstack/query-core/build/modern/index.js');

let asked = 0;
let wrong = 0;
const is = (what, want, got) => {
    asked++;
    if (JSON.stringify(want) !== JSON.stringify(got)) {
        wrong++;
        console.log(`WRONG ${what}: wanted ${JSON.stringify(want)}, got ${JSON.stringify(got)}`);
    }
};
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));

/** Watches the question for a while, as a mounted menu entry does: no new mount, no focus. */
async function watch(uuid, answers, ms) {
    const client = new QueryClient();
    let calls = 0;
    const observer = new QueryObserver(
        client,
        hereQuery(uuid, async () => {
            const next = answers[Math.min(calls++, answers.length - 1)];
            if (typeof next === 'number') throw Object.assign(new Error('no'), { response: { status: next } });
            return { fits: next };
        })
    );
    const stop = observer.subscribe(() => {});
    await sleep(ms);
    const data = observer.getCurrentResult().data;
    stop();
    client.clear();
    return { calls, fits: data?.fits };
}

const [failedOnce, refused, gone, plain, none] = await Promise.all([
    watch('a', [500, true], 7000),
    watch('b', [403], 7000),
    watch('c', [404], 7000),
    watch('d', [false], 7000),
    watch(undefined, [true], 500),
]);
is('a failed answer is asked again while the entry is there', { calls: 2, fits: true }, failedOnce);
is('"not yours" is an answer', { calls: 1, fits: false }, refused);
is('"not there" is an answer', { calls: 1, fits: false }, gone);
is('another game is asked once', { calls: 1, fits: false }, plain);
is('nothing to ask', { calls: 0, fits: false }, none);
// A page of a hotel or an empty body instead of an answer: a failure with a word of its own, never data.
const tried = (data) => {
    try {
        return answered(data);
    } catch (error) {
        return error.response.status;
    }
};
is('what is no answer', [502, 502, 502, 502, { a: 1 }], ['<html>', '', null, [], { a: 1 }].map(tried));
// The dialog of the panel says left. Ours starts where the language starts.
const styles = (await import('node:fs')).readFileSync(new URL('../src/styles.css', import.meta.url), 'utf8');
is('dialogs start where the language starts', true, /\[data-dontstarve\] h2,\s*\.dstar-ask \{[^}]*text-align: start;/.test(styles));
is('the bar with Save stands above the bar of a phone', true, /max-width: 1023px\) \{\s*\.dstar-save \{\s*bottom: calc\(4\.75rem/.test(styles));
const words = { 'set.pvp': 'Player fights', 'set.max_players': 'Player limit' };
is('settings by the names people know', ['Player limit', 'Player fights', 'own_thing', 'A b'], called((key) => words[key] ?? key, 'max_players, pvp, own_thing, A b'));
const sent = [];
const press = once((value) => sent.push(value));
press.go({ text: 'a' });
press.go({ text: 'a' });
press.go({ text: 'b' });
press.done();
press.go({ text: 'b' });
is('pressed twice is sent once, and again when it is over', ['a', 'b', 'b'], sent.map((one) => one.text));
console.log(`${asked} asked, ${wrong} wrong`);
process.exit(wrong ? 1 : 0);
