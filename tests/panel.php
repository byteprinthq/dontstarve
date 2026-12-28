<?php

// The extension on a real panel and node with a pretended game (game.py): tests/run.sh <panel>
declare(strict_types=1);

use DontStarve\Ini;
use DontStarve\Job;
use DontStarve\Look;
use DontStarve\Lua;
use DontStarve\Place;
use DontStarve\Plan;
use DontStarve\Worlds;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\ServerVariable;
use Pterodactyl\Models\Subuser;

require __DIR__.'/setup.php';
const FILE = HOME.'/cluster.ini';
const WORD = 'pds-g^KU_test1234^AbCdEfGhIjKlMnOp0123456789+=';
$text = fn (string $path): string => (string) rescue(fn () => $files->getContent('/'.$path), '', false);
$put = fn (string $path, string $bytes) => $files->putContent('/'.$path, $bytes);
$folder = function (string $path) use ($files): void {
    $at = '';
    foreach (explode('/', $path) as $name) {
        rescue(fn () => $files->createDirectory($name, $at ?: '/'), report: false);
        $at .= "/$name";
    }
};
$has = fn (string $path): bool => Place::of($server->fresh())->files->has($path);
$value = fn (string $id): ?string => Ini::read($text(FILE))?->value($id);
$row = fn (string $id): array => collect($json('rows'))->firstWhere('id', $id) ?? [];
$words = fn (): array => array_column($json('problems') ?? [], 'word');
$mark = function (string $page = 'settings') use ($ask, &$full, $json): ?string {
    $ask($full, 'GET', "/$page");

    return $json('mark');
};
$log = fn (string $event): bool => ActivityLog::query()->where('event', "server:dontstarve.$event")->whereHas('subjects', fn ($some) => $some->where('subject_id', $server->id))->exists();
$variable = fn (string $name): ?string => ServerVariable::query()->where('server_id', $server->id)->whereRelation('variable', 'env_variable', $name)->value('variable_value');
$forget = fn () => Cache::forget('dontstarve:look:'.$server->id);
$now = ['restart' => ['minutes' => [], 'message' => '']];
// What the node and Steam answer can be bent once: $bend gets every question and gives an answer of its own, or null. Steam itself is never asked here.
$bend = null;
$steam = ['378160973' => ['title' => 'Global Positions', 'tags' => ['all_clients_require_mod']], '350811795' => ['title' => 'Only for me', 'tags' => ['client_only_mod']], '111' => ['title' => 'Of another game', 'consumer_app_id' => 4000], '222' => ['title' => 'Server only']];
$steps = 0;
Http::fake(function ($question) use (&$bend, $steam, &$steps) {
    if ($bend !== null && ($answer = $bend($question)) !== null) {
        return $answer;
    }
    if (! str_contains($question->url(), 'steampowered')) {
        return null;
    }
    $steps++;
    if (str_contains($question->url(), 'GetCollectionDetails')) {
        return Http::response(['response' => ['collectiondetails' => [$question['publishedfileids[0]'] === '900' ? ['result' => 1, 'children' => [['publishedfileid' => '378160973', 'filetype' => 0], ['publishedfileid' => '222', 'filetype' => 0], ['publishedfileid' => '901', 'filetype' => 2]]] : ['result' => 9]]]]);
    }
    $all = [];
    for ($n = 0; $n < (int) $question['itemcount']; $n++) {
        $id = (string) $question["publishedfileids[$n]"];
        $all[] = isset($steam[$id]) ? ['publishedfileid' => $id, 'result' => 1, 'consumer_app_id' => 322330, 'time_updated' => 5, 'tags' => array_map(fn (string $tag): array => ['tag' => $tag], $steam[$id]['tags'] ?? [])] + ['title' => $steam[$id]['title']] : ['publishedfileid' => $id, 'result' => 9];
        isset($steam[$id]['consumer_app_id']) && $all[$n]['consumer_app_id'] = $steam[$id]['consumer_app_id'];
    }

    return Http::response(['response' => ['publishedfiledetails' => $all]]);
});
foreach ([...array_keys($steam), '333'] as $id) {
    Cache::forget("dontstarve:mod:$id");
}
Cache::forget('dontstarve:steam:away');
try {
    // Who gets in, on every route. A viewer has only "view" and may list files.
    $stamp = '2026-01-01_00-00-00-abcd';
    $plan = ['on' => false, 'minutes' => [], 'copy' => false];
    $person = 'KU_person99';
    $routes = [['GET', '/here', [], 200], ['GET', '/overview', [], 200], ['GET', '/now', [], 200], ['GET', '/plan', [], 200], ['GET', '/settings', [], 403], ['GET', '/world', [], 403], ['GET', '/players', [], 403], ['GET', '/worlds', [], 403], ['GET', '/worlds/link', ['copy' => $stamp], 403], ['GET', '/mods', [], 403], ['GET', '/mods/options', ['name' => 'workshop-1'], 403], ['GET', '/mods/find', ['typed' => '1'], 403],
        ['POST', '/say', ['text' => 'x'], 403], ['POST', '/save', [], 403], ['POST', '/restart', [], 403], ['PUT', '/plan/restart', $plan, 403], ['POST', '/settings', ['values' => ['/GAMEPLAY.pvp' => true]], 403], ['POST', '/token', ['token' => WORD], 403], ['POST', '/world', ['shard' => 'Master', 'values' => ['day' => 'longday']], 403],
        ...array_map(fn (string $area): array => ['POST', '/past', ['area' => $area, 'id' => $stamp], 403], ['settings', 'token', 'world', 'people', 'mods']),
        ['POST', '/players', ['act' => 'keep', 'id' => $person], 403], ['POST', '/players', ['act' => 'admin', 'id' => $person], 403],
        ['POST', '/worlds/copy', [], 403], ['POST', '/worlds/back', ['copy' => $stamp], 403], ['POST', '/worlds/fresh', [], 403], ['POST', '/worlds/rollback', ['count' => 1, 'copy' => false], 403], ['POST', '/worlds/forget', ['copy' => $stamp], 403], ['POST', '/worlds/upload', [], 403], ['POST', '/worlds/take', ['file' => 'a.zip'], 403], ['POST', '/worlds/gone', ['file' => 'a.zip'], 403],
        ['POST', '/mods', ['add' => ['222']], 403]];
    foreach ($routes as [$method, $path, $body, $want]) {
        $name = "$method $path ".($body['act'] ?? $body['area'] ?? '');
        $is("viewer $name", $want, $ask($viewer, $method, $path, $body));
        $is("stranger $name", 404, $ask($stranger, $method, $path, $body));
        $is("nobody $name", 401, $ask(null, $method, $path, $body));
        if ($want === 403) {
            \Plans\Plans::$open = false;
            $is("closed $name", 403, $ask($full, $method, $path, $body));
            \Plans\Plans::$open = true;
        }
    }
    // Each kind of change needs its own right and nothing else opens it.
    $helper = Subuser::query()->where('user_id', $some->id)->where('server_id', $server->id)->first();
    $mine = $helper->permissions;
    foreach (['settings' => ['/settings', '/past settings'], 'token' => ['/token', '/past token'], 'players' => ['/say', '/players', '/players keep', '/past people'], 'admins' => ['/players admin', '/past people'], 'worlds' => ['/world', '/worlds', '/worlds/link', '/worlds/copy', '/worlds/back', '/worlds/fresh', '/worlds/rollback', '/worlds/forget', '/worlds/upload', '/worlds/take', '/worlds/gone', '/past world'],
        'mods' => ['/mods', '/mods/options', '/mods/find', '/past mods'], 'restart' => ['/save', '/restart', '/plan/restart']] as $right => $paths) {
        $helper->forceFill(['permissions' => array_values(array_diff($mine, ["ext.dontstarve.$right"]))])->save();
        foreach ($routes as [$method, $path, $body, $want]) {
            if ($want === 403 && in_array(trim($path.' '.($body['act'] ?? $body['area'] ?? '')), $paths, true)) {
                $is("all but $right: $method $path ".($body['area'] ?? ''), 403, $ask($some, $method, $path, $body));
            }
        }
    }
    // The console, the files and the power of the panel are asked for as well.
    foreach (['control.console' => ['/say', '/save', '/worlds/rollback'], 'file.update' => ['/settings', '/token', '/world', '/players keep', '/mods', '/worlds/copy', '/worlds/fresh', '/worlds/take'], 'control.stop' => ['/restart', '/plan/restart']] as $right => $paths) {
        $helper->forceFill(['permissions' => array_values(array_diff($mine, [$right]))])->save();
        foreach ($routes as [$method, $path, $body, $want]) {
            if ($method !== 'GET' && in_array(trim($path.' '.($body['act'] ?? $body['area'] ?? '')), $paths, true)) {
                $is("without $right: $method $path", 403, $ask($some, $method, $path, $body));
            }
        }
    }
    $helper->forceFill(['permissions' => $mine])->save();

    // Nothing there yet
    $is('no file', [200, 'both', true, true], [$ask($full, 'GET', '/overview'), $json('mode'), in_array('no_config', $words(), true), in_array('token_missing', $words(), true)]);
    $is('no form either', [200, 'missing', HOME], [$ask($full, 'GET', '/settings'), $json('trouble'), $json('folder')]);
    $is('no world', [409, 'no_world'], [$ask($full, 'POST', '/worlds/copy'), $json('stop')]);
    $folder(HOME.'/Master');
    $folder(HOME.'/Caves');
    $put(FILE, cluster());
    $put(HOME.'/Master/server.ini', shard(true, $spot->port));
    $put(HOME.'/Caves/server.ini', shard(false, 11000));
    $put(HOME.'/Master/worldgenoverride.lua', WORLDGEN);
    $put(HOME.'/Caves/worldgenoverride.lua', "return {\n    override_enabled = true,\n    worldgen_preset = \"DST_CAVE\",\n    overrides = { day = \"onlynight\" },\n}\n");
    $is('first look', [200, 'offline', 'My world', 16, [['Master', true, false, 'off'], ['Caves', false, true, 'off']]], [$ask($full, 'GET', '/overview'), $json('state'), $json('name'), $json('most'), array_map(fn (array $one): array => array_values($one), $json('worlds'))]);
    $is('what is said', ['token_missing', 'caves_port'], $words());
    $is('the form', [200, null, 'My world', 'silent', 'as it is', ['Master', 'Caves']], [$ask($full, 'GET', '/settings'), $json('trouble'), $row('/NETWORK.cluster_name')['value'], $row('/NETWORK.new_thing')['group'], $row('/NETWORK.new_thing')['value'], $json('shards')]);
    $is('secrets stay here', [null, true, null, null, false], [$row('/NETWORK.cluster_password')['value'], $row('/NETWORK.cluster_password')['set'], $row('/NETWORK.new_secret')['value'], $row('/SHARD.cluster_key')['value'], str_contains((string) $last->getContent(), 'hidden')]);
    $is('the start command wins', [16, true, true, false], [$row('/GAMEPLAY.max_players')['value'], $row('/GAMEPLAY.max_players')['bound'], $row('/GAMEPLAY.max_players')['open'], $row('/SHARD.master_port')['open']]);
    $is('the world of a world stays', [true, true], [$row('Caves/SHARD.id')['shut'], $row('Master/SHARD.is_master')['shut']]);
    $is('for whom the start is closed', [200, false], [$ask($some, 'GET', '/settings'), $row('/NETWORK.cluster_name')['open']]);

    // Changing with the server off
    $save = fn (array $values, array $more = [], $who = null): int => $ask($who ?? $full, 'POST', '/settings', ['values' => $values, 'mark' => $mark()] + $more);
    $before = $text(FILE);
    $is('save', 200, $save(['/GAMEPLAY.pvp' => true, '/NETWORK.cluster_description' => 'Ünï "one" [b] ; $(id) `x`', '/NETWORK.cluster_password' => 'let me in', '/NETWORK.new_thing' => 'another', '/NETWORK.whitelist_slots' => 2]));
    $is('done', ['done', true], [$work()?->status, $log('settings')]);
    $is('written', ['true', 'Ünï "one" [b] ; $(id) `x`', 'let me in', 'another', '2', 'hidden-too'], array_map($value, ['GAMEPLAY.pvp', 'NETWORK.cluster_description', 'NETWORK.cluster_password', 'NETWORK.new_thing', 'NETWORK.whitelist_slots', 'NETWORK.new_secret']));
    $is('comments stayed', [substr_count($before, "\n") + 1, true], [substr_count($text(FILE), "\n"), str_starts_with($text(FILE), '; made by the installer')]);
    $good = $text(FILE);
    foreach ([['/GAMEPLAY.game_mode' => 'x'], ['/GAMEPLAY.pvp' => 'yes'], ['/GAMEPLAY.max_players' => 0], ['/GAMEPLAY.max_players' => '5'], ['/NETWORK.tick_rate' => 14], ['/NETWORK.tick_rate' => 1.5], ['/NETWORK.cluster_description' => "a\n[SHARD]"], ['/NETWORK.cluster_description' => "a\u{202e}b"], ['/NETWORK.cluster_description' => ['a']], ['/NETWORK.cluster_description' => null], ['/NETWORK.cluster_description' => str_repeat('a', 501)],
        ['/NETWORK.unheard' => '1'], ['pvp' => true], ['../x/NETWORK.server_port' => 5000], ['Unheard/NETWORK.server_port' => 5000], ['Caves/SHARD.id' => '5'], ['Master/SHARD.is_master' => false], ['Caves/NETWORK.server_port' => 80]] as $bad) {
        $is('refused '.json_encode($bad), 422, $save($bad));
    }
    $is('nothing of that was written', $good, $text(FILE));
    $is('no values', [422, 'value'], [$ask($full, 'POST', '/settings', ['values' => 'x']), $json('stop')]);
    $is('without having looked', [409, 'changed'], [$ask($full, 'POST', '/settings', ['values' => ['/GAMEPLAY.pvp' => false]]), $json('stop')]);
    $old = $mark();
    $put(FILE, str_replace('pvp = true', 'pvp = false', $good));
    $is('somebody else was faster', [409, 'changed', 'false'], [$ask($full, 'POST', '/settings', ['values' => ['/GAMEPLAY.pvp' => true], 'mark' => $old]), $json('stop'), $value('GAMEPLAY.pvp')]);
    $is('through the variable', [200, 'done', '12', 'endless', 'New "name"'], [$save(['/GAMEPLAY.max_players' => 12, '/GAMEPLAY.game_mode' => 'endless', '/NETWORK.cluster_name' => 'New "name"']), $work()?->status, $variable('MAX_PLAYERS'), $variable('GAME_MODE'), $variable('CLUSTER_NAME')]);
    $is('the rule of the egg', [422, 'variable'], [$save(['/GAMEPLAY.max_players' => 30]), $json('stop')]);
    $is('closed value', [403, 'fixed'], [$save(['/GAMEPLAY.max_players' => 9], [], $some), $json('stop')]);
    $is('a value the egg writes itself', [403, 'fixed'], [$save(['/SHARD.master_port' => 12000]), $json('stop')]);
    $is('a port of the start command', [403, 'fixed'], [$save(['Caves/NETWORK.server_port' => 11002]), $json('stop')]);
    $is('a file of a world', [200, 'done', '27020'], [$save(['Caves/STEAM.master_server_port' => 27020]), $work()?->status, Ini::read($text(HOME.'/Caves/server.ini'))->value('STEAM.master_server_port')]);
    $is('an emptied password', [200, 'done', '', 'let me in'], [$save(['/NETWORK.cluster_password' => '']), $work()?->status, $value('NETWORK.cluster_password'), $save(['/NETWORK.cluster_password' => 'let me in']) === 200 && $work() !== null ? $value('NETWORK.cluster_password') : null]);

    // The way back
    $past = fn (string $area, ?string $id, bool $look = false, array $more = []): int => $ask($full, 'POST', '/past', ['area' => $area, 'id' => $id, 'look' => $look] + $more);
    $ask($full, 'GET', '/settings');
    $states = $json('before');
    $first = end($states);
    $is('earlier states', true, count($states) >= 3);
    $is('look at the first', [200, 'false'], [$past('settings', $first['id'], true), collect($json('changes'))->firstWhere('name', 'NETWORK.new_thing') === null ? null : 'false']);
    $is('without passwords', [null, false], [collect($json('changes'))->firstWhere('name', 'NETWORK.cluster_password')['from'] ?? null, str_contains((string) $last->getContent(), 'let me in') || str_contains((string) $last->getContent(), 'hidden-word')]);
    $is('put it back', [200, 'done', 'as it is', 'hidden-word'], [$past('settings', $first['id']), $work()?->status, $value('NETWORK.new_thing'), $value('NETWORK.cluster_password')]);
    $is('no way out', [422, 422, 404], [$past('settings', '../../../etc/passwd'), $past('etc', $first['id']), $past('settings', $stamp)]);
    // A note somebody changed on the server brings back nothing but files of this page.
    $odd = '2026-01-02_00-00-00-abcd';
    $folder(".dontstarve/before/settings/$odd");
    foreach (['../x', 'game.py', HOME.'/../x/cluster.ini', HOME.'/adminlist.txt', HOME.'/Master/../../server.ini'] as $bad) {
        $put(".dontstarve/before/settings/$odd/note.json", json_encode([['path' => $bad, 'there' => false]]));
        $is("not such a file: $bad", 404, $past('settings', $odd));
    }
    $files->deleteFiles('/.dontstarve/before/settings', [$odd]);

    // Two people save in the same moment, both from the same page: nothing the first one wrote may be lost
    $race = function (array $change, array $values, array $more = []) use (&$bend, $ask, $full, $put, $text, $mark): int {
        $mark = $mark();
        $was = $text(FILE);
        $seen = false;
        $bend = function ($question) use (&$bend, &$seen, $put, $was, $change): null {
            if ($seen) {
                $bend = null;
                $put(FILE, Ini::read($was)->with($change)->text);
            }
            $seen = str_contains(urldecode($question->url()), 'files/contents?file=/'.FILE);

            return null;
        };
        $code = $ask($full, 'POST', '/settings', ['values' => $values, 'mark' => $mark] + $more);
        $bend = null;

        return $code;
    };
    $is('two at once', [200, 'done', 'Of the other', 'true'], [$race(['NETWORK.cluster_description' => 'Of the other'], ['/GAMEPLAY.pvp' => true]), $work()?->status, $value('NETWORK.cluster_description'), $value('GAMEPLAY.pvp')]);
    $is('two at once, the same setting', [409, 'changed', 'First'], [$race(['NETWORK.cluster_description' => 'First'], ['/NETWORK.cluster_description' => 'Second']), $json('stop'), $value('NETWORK.cluster_description')]);

    // The token: written, never shown, in no table and no log
    $is('no token', [422, 422, 422], [$ask($full, 'POST', '/token', ['token' => 'short']), $ask($full, 'POST', '/token', ['token' => str_repeat('a b ', 20)]), $ask($full, 'POST', '/token', ['token' => ''])]);
    $is('the token', [200, WORD, true], [$ask($full, 'POST', '/token', ['token' => ' '.WORD."\n"]), $text(HOME.'/cluster_token.txt'), $log('token')]);
    $ask($full, 'POST', '/token', ['token' => $second = strrev(WORD)]);
    $is('nobody reads it', [200, true, false, false], [$ask($full, 'GET', '/settings'), $json('token.set'), $json('token.odd'), str_contains((string) $last->getContent(), 'KU_test1234')]);
    $id = $json('token.before.0.id');
    $is('nor in a comparison', [200, [['file' => 'cluster_token.txt', 'name' => '', 'from' => null, 'to' => null]]], [$past('token', $id, true), $json('changes')]);
    $is('the token of before', [200, WORD], [$past('token', $id), $text(HOME.'/cluster_token.txt')]);
    $is('who may not set it is not told', [200, null], [$ask($full, 'GET', '/settings') === 200 && $helper->forceFill(['permissions' => array_values(array_diff($mine, ['ext.dontstarve.token']))])->save() ? $ask($some, 'GET', '/settings') : 0, $json('token')]);
    $helper->forceFill(['permissions' => $mine])->save();
    $is('nowhere in the panel', [false, false], [DB::table('dontstarve_jobs')->where('data', 'like', '%KU_test1234%')->exists(), ActivityLog::query()->where('properties', 'like', '%KU_test1234%')->exists()]);
    $save(['/NETWORK.cluster_password' => 'never-kept-word']);
    $work();
    $is('no password in the jobs', ['never-kept-word', false], [$value('NETWORK.cluster_password'), DB::table('dontstarve_jobs')->where('data', 'like', '%never-kept-word%')->exists()]);

    // A file nobody can read
    $whole = $text(FILE);
    $put(FILE, $bad = "[NETWORK]\nthis is no setting\n");
    $is('a broken file', [200, true, 'broken'], [$ask($full, 'GET', '/overview'), in_array('config_broken', $words(), true), $ask($full, 'GET', '/settings') === 200 ? $json('trouble') : null]);
    $is('it is not written', [409, 'config_broken', $bad], [$ask($full, 'POST', '/settings', ['values' => ['/GAMEPLAY.pvp' => false], 'mark' => $json('mark')]), $json('stop'), $text(FILE)]);
    $is('mended with the state of before', [200, 'done', true], [$past('settings', $first['id']), $work()?->status, Ini::read($text(FILE)) !== null]);
    $put(FILE, $whole);

    // How the worlds are
    $is('worlds', [200, ['Master', 'Caves'], [false, true], [true, false]], [$ask($full, 'GET', '/world'), array_column($json('worlds'), 'shard'), array_column($json('worlds'), 'caves'), array_column($json('worlds'), 'main')]);
    $world = fn (int $n, string $id): ?array => collect($json("worlds.$n.rows"))->firstWhere('id', $id);
    $is('what stands there', ['default', 'longseason', '', 'SURVIVAL_TOGETHER', true, 'other'], [$world(0, 'day')['value'], $world(0, 'autumn')['value'], $world(0, 'winter')['value'], $world(0, 'settings_preset')['value'], $world(0, 'season_start')['closed'], $world(0, 'own_mod_thing')['group']]);
    $is('beside the main world', ['other', false, null], [$world(1, 'day')['group'], $world(1, 'day')['open'], $world(1, 'autumn')]);
    $shape = function (array $values, string $shard = 'Master', array $more = []) use ($ask, $full, $json): int {
        $ask($full, 'GET', '/world');

        return $ask($full, 'POST', '/world', ['shard' => $shard, 'values' => $values, 'mark' => collect($json('worlds'))->firstWhere('shard', $shard)['mark'] ?? 'x'] + $more);
    };
    $gen = HOME.'/Master/worldgenoverride.lua';
    $is('changed', [200, 'done', str_replace(['"default",   --', "        ['autumn'] = 'longseason',\n", "{ 1 }),\n"], ['"longday",   --', '', "{ 1 }),\n        winter = \"noseason\",\n"], WORLDGEN)], [$shape(['day' => 'longday', 'autumn' => '', 'winter' => 'noseason']), $work()?->status, $text($gen)]);
    foreach ([['day' => 'x'], ['day' => ['a']], ['day' => null], ['season_start' => 'winter'], ['own_mod_thing' => 'no'], ['unheard' => 'default'], ['day' => "\"} os.exit() --"]] as $bad) {
        $is('refused '.json_encode($bad), 422, $shape($bad));
    }
    $is('beside: not here', [422, 404], [$shape(['day' => 'longday'], 'Caves'), $shape(['day' => 'longday'], '../Master')]);
    $is('from an old page', [409, 'changed'], [$ask($full, 'POST', '/world', ['shard' => 'Master', 'values' => ['day' => 'default'], 'mark' => 'x']), $json('stop')]);
    $ask($full, 'GET', '/world');
    $id = $json('before.0.id');
    $is('and back', [200, 'default', 'longday'], [$past('world', $id, true), collect($json('changes'))->firstWhere('name', 'overrides.day')['to'] ?? null, collect($json('changes'))->firstWhere('name', 'overrides.day')['from'] ?? null]);
    $is('letter for letter', [200, 'done', WORLDGEN], [$past('world', $id), $work()?->status, $text($gen)]);
    $put($gen, $program = "local x = os.time()\nreturn { override_enabled = true, overrides = { day = x } }\n");
    $is('a program is left alone', [200, 'worldgenoverride.lua', [], 422, $program], [$ask($full, 'GET', '/world'), $json('worlds.0.trouble'), $json('worlds.0.rows'), $shape(['day' => 'longday']), $text($gen)]);
    $is('and it is said', [200, true], [$ask($full, 'GET', '/overview'), in_array('lua_world', $words(), true)]);
    $put($gen, "return {\n  override_enabled = true,\n  misc = { day = 'longday', weather = 'rare' }, overrides = { day = 'default' },\n}\n");
    $is('an old file, with tables of their own', [200, null, 'longday', 'rare', 200, 'done', "return {\n  override_enabled = true,\n  misc = { day = \"noday\",  }, overrides = { day = \"noday\", winter = \"noseason\" },\n}\n"], [$ask($full, 'GET', '/world'), $json('worlds.0.trouble'), $world(0, 'day')['value'], $world(0, 'weather')['value'], $shape(['day' => 'noday', 'weather' => '', 'winter' => 'noseason']), $work()?->status, $text($gen)]);
    $put($gen, "-- nothing yet\n");
    $is('only comments', [200, null, 200, 'done', "-- nothing yet\nreturn {\n    override_enabled = true,\n    overrides = { day = \"longday\" },\n}\n"], [$ask($full, 'GET', '/world'), $json('worlds.0.trouble'), $shape(['day' => 'longday']), $work()?->status, $text($gen)]);
    $put($gen, WORLDGEN);

    // Mods, in both worlds alike
    $setup = 'mods/dedicated_server_mods_setup.lua';
    $list = fn (string $shard): string => $text(HOME."/$shard/modoverrides.lua");
    $put($setup, "-- the words of the makers\n--ServerModSetup(\"1\")\n");
    $put(HOME.'/Master/modoverrides.lua', "return {\n  [\"my own\"] = { enabled = true },\n}\n");
    $mods = fn (array $want, array $more = [], $who = null): int => $ask($who ?? $full, 'POST', '/mods', $want + ['mark' => $mark('mods')] + $more);
    $is('found', [200, [['id' => '378160973', 'name' => 'Global Positions', 'fits' => true, 'side' => 'both']]], [$ask($full, 'GET', '/mods/find', ['typed' => 'https://steamcommunity.com/sharedfiles/filedetails/?id=378160973']), $json('mods')]);
    $is('a collection', [200, ['378160973', '222']], [$ask($full, 'GET', '/mods/find', ['typed' => '900']), array_column($json('mods'), 'id')]);
    $is('not found', [404, 'mod_unknown', 422, 'mod_number'], [$ask($full, 'GET', '/mods/find', ['typed' => '333']), $json('stop'), $ask($full, 'GET', '/mods/find', ['typed' => 'https://evil.test/?id=1']), $json('stop')]);
    $is('added', [200, 'done'], [$mods(['add' => ['378160973', '222']]), $work()?->status]);
    $is('in every list', [true, true, true, true, true], [str_contains($text($setup), 'ServerModSetup("378160973")'), str_starts_with($text($setup), '-- the words of the makers'), Lua::find(Lua::page($list('Master')), ['workshop-222', 'enabled'])['value'], Lua::find(Lua::page($list('Caves')), ['workshop-222', 'enabled'])['value'], str_contains($list('Master'), '"my own"')]);
    $is('the page of mods', [200, ['Global Positions', null, 'Server only'], [true, false, true], ['both', null, 'server'], [false, false, false]], [$ask($full, 'GET', '/mods'), array_column($json('mods'), 'title'), array_column($json('mods'), 'alike'), array_column($json('mods'), 'side'), array_column($json('mods'), 'here')]);
    $asks = $steps;
    $ask($full, 'GET', '/mods');
    $is('Steam is not asked again', $asks, $steps);
    foreach ([[['add' => ['350811795']], 'mod_player'], [['add' => ['111']], 'mod_other'], [['add' => ['1 2']], 'mod_number'], [['add' => ['222'], 'on' => ['workshop-222' => true]], 'nothing'], [[], 'value'], [['set' => 'x'], 'value'], [['set' => ['workshop-222' => ['a' => [1]]]], 'value'], [['set' => ['workshop-222' => ['a' => 1]]], 'value_of']] as [$bad, $why]) {
        $is('no mods '.json_encode($bad), $why, [$mods($bad), $json('stop')][1]);
    }
    foreach ([['drop' => ['../x']], ['drop' => ['workshop-9']], ['on' => ['workshop-9' => true]], ['add' => ['333']]] as $bad) {
        $is('no such mod '.json_encode($bad), 404, $mods($bad));
    }
    $bend = fn ($question) => str_contains($question->url(), 'steampowered') ? Http::response('busy', 503) : null;
    $is('Steam is away', [503, 'steam'], [$ask($full, 'GET', '/mods/find', ['typed' => '444']), $json('stop')]);
    $is('the page still opens', 200, $ask($full, 'GET', '/mods'));
    $bend = null;
    Cache::forget('dontstarve:steam:away');
    \Plans\Plans::$limits = ['mods' => false];
    $is('the plan has no mods', [[403, 'plan'], [403, 'plan']], [[$mods(['add' => ['222']]), $json('stop')], [$mods(['on' => ['my own' => true]]), $json('stop')]]);
    $is('but fewer', [200, 'done', false, false], [$mods(['on' => ['workshop-222' => false]]), $work()?->status, Lua::find(Lua::page($list('Master')), ['workshop-222', 'enabled'])['value'], Lua::find(Lua::page($list('Caves')), ['workshop-222', 'enabled'])['value']]);
    \Plans\Plans::$limits = [];
    $folder('mods/workshop-378160973');
    $put('mods/workshop-378160973/modinfo.lua', MODINFO);
    $is('options', [200, 'Bigger "Bags"', '1.2.3', true, true, ['size', 'night'], 'How <b>large</b>'], [$ask($full, 'GET', '/mods/options', ['name' => 'workshop-378160973']), $json('title'), $json('version'), $json('both'), $json('part'), array_column($json('options'), 'name'), $json('options.0.about')]);
    $is('set', [200, 'done', 2.5, true], [$mods(['set' => ['workshop-378160973' => ['size' => 2.5, 'night' => true]]]), $work()?->status, Lua::find(Lua::page($list('Caves')), ['workshop-378160973', 'configuration_options', 'size'])['value'], Lua::find(Lua::page($list('Master')), ['workshop-378160973', 'configuration_options', 'night'])['value']]);
    foreach ([['size' => 3], ['size' => '1'], ['night' => 'x'], ['key' => 'K'], ['unheard' => 1]] as $bad) {
        $is('no option '.json_encode($bad), 422, $mods(['set' => ['workshop-378160973' => $bad]]));
    }
    $is('of no mod', [404, 404], [$ask($full, 'GET', '/mods/options', ['name' => '../../x']), $ask($full, 'GET', '/mods/options', ['name' => 'workshop-9'])]);
    $is('dropped', [200, 'done', false, null], [$mods(['drop' => ['workshop-222']]), $work()?->status, str_contains($text($setup), '222'), Lua::find(Lua::page($list('Caves')), ['workshop-222'])]);
    $ask($full, 'GET', '/mods');
    $id = $json('before.0.id');
    $is('and back in all lists', [200, 'done', true, true], [$past('mods', $id), $work()?->status, str_contains($text($setup), '"222"'), Lua::find(Lua::page($list('Caves')), ['workshop-222']) !== null]);
    $is('from an old page of mods', [409, 'changed'], [$ask($full, 'POST', '/mods', ['drop' => ['workshop-222'], 'mark' => 'x']), $json('stop')]);
    $list_was = $list('Caves');
    $put(HOME.'/Caves/modoverrides.lua', "local a = {}\nreturn a\n");
    $is('a program among the lists', [422, 'lua_mods', "local a = {}\nreturn a\n"], [$mods(['drop' => ['workshop-222']]), $json('stop'), $list('Caves')]);
    $put(HOME.'/Caves/modoverrides.lua', $list_was);

    // People with the server off
    $act = fn (array $body, $who = null): int => $ask($who ?? $full, 'POST', '/players', $body);
    $put(HOME.'/adminlist.txt', "# mine\nKU_owner123\n");
    $is('lists', [200, 'done', 'done', 'done'], [$act(['act' => 'admin', 'id' => $person]), $work()?->status, $act(['act' => 'keep', 'id' => $person]) === 200 ? $work()?->status : null, $act(['act' => 'ban', 'id' => 'KU_bad12345', 'length' => 'ever', 'name' => 'Bad']) === 200 ? $work()?->status : null]);
    $is('in the files', ["# mine\nKU_owner123\n$person\n", "$person\n", "KU_bad12345\n"], [$text(HOME.'/adminlist.txt'), $text(HOME.'/whitelist.txt'), $text(HOME.'/blocklist.txt')]);
    $is('read again', [200, ['KU_owner123', $person], [$person], ['KU_bad12345'], 0], [$ask($full, 'GET', '/players'), $json('admin'), $json('white'), $json('block'), $json('slots')]);
    $is('away', [200, 200, 200], [$act(['act' => 'unadmin', 'id' => $person]), $act(['act' => 'unkeep', 'id' => $person]), $act(['act' => 'unban', 'id' => 'KU_bad12345'])]);
    $is('only the one', ["# mine\nKU_owner123\n", '', ''], [$text(HOME.'/adminlist.txt'), $text(HOME.'/whitelist.txt'), $text(HOME.'/blocklist.txt')]);
    $ask($full, 'GET', '/players');
    $id = $json('before.0.id');
    $is('and back', [200, "KU_bad12345\n"], [$past('people', $id), $text(HOME.'/blocklist.txt')]);
    foreach ([['act' => 'x', 'id' => $person], ['act' => 'ban', 'id' => $person], ['act' => 'ban', 'id' => $person, 'length' => 'day'], ['act' => 'ban', 'id' => $person, 'length' => '9'], ['act' => 'keep', 'id' => 'Ann'], ['act' => 'admin', 'id' => "KU_a1234\nKU_b1234"], ['act' => 'admin', 'id' => ''], ['act' => 'admin', 'id' => ['a']]] as $bad) {
        $is('refused '.json_encode($bad), 422, $act($bad));
    }

    // A disk that is full: the file that counts is never half
    $put('ballast', str_repeat('x', 3_000_000));
    $server->forceFill(['disk' => 1])->save();
    retry(8, fn () => Daemon::server($server->fresh())->sync(), 3000);
    $whole = $text(FILE);
    $stop = null;
    $until(function () use ($save, $json, &$stop, $work): bool {
        $save(['/GAMEPLAY.pause_when_empty' => true]);
        $stop = $json('stop') ?? $work()?->note;

        return $stop === 'full';
    }, 60);
    $is('full disk', ['full', false, true], [$stop, $has(FILE.'.new'), Ini::read($text(FILE)) !== null]);
    $server->forceFill(['disk' => 500])->save();
    retry(8, fn () => Daemon::server($server->fresh())->sync(), 3000);
    $files->deleteFiles('/', ['ballast']);
    $until(fn (): bool => rescue(fn (): bool => $put('room', 'x') !== null, false, false), 40);
    $put(FILE, $whole);

    // Off: what needs the game says so
    foreach ([['/say', ['text' => 'x']], ['/save', []], ['/players', ['act' => 'kick', 'id' => $person]], ['/worlds/rollback', ['count' => 1, 'copy' => false]], ['/worlds/fresh', ['console' => true]], ['/restart', $now]] as [$path, $body]) {
        $is("off: $path", [409, 'offline'], [$ask($full, 'POST', $path, $body), $json('stop')]);
    }
    $power('start');
    $is('runs', 'running', $state());
    $is('started with what was set', ['players=12 port='.$spot->port.' mode=endless pvp=true password=yes token='.strlen(WORD).' mods=my own,workshop-378160973', true], [$text('booted-Master.txt'), str_ends_with($text('booted-Caves.txt'), 'mods=workshop-378160973')]);

    // Players, with names that want to be something else
    $put('people', "KU_ann12345|Ann|wilson|x\nKU_evil1234|<script> (KU_x) [1] <y>|nil|\n");
    $forget();
    $is('who is on', [200, 'running', ['Ann', '<script> (KU_x) [1] <y>'], ['wilson', ''], [true, false]], [$ask($full, 'GET', '/players'), $json('state'), array_column($json('players') ?? [], 'name'), array_column($json('players') ?? [], 'as'), array_column($json('players') ?? [], 'admin')]);
    $is('the overview', [200, 2, 12, 'autumn', 5, 'day', ['runs', 'joined']], [$ask($full, 'GET', '/overview'), $json('count'), $json('day'), $json('season'), $json('left'), $json('phase'), array_column($json('worlds'), 'state')]);
    $is('names only with the right', [200, 2, []], [$ask($viewer, 'GET', '/overview'), $json('count'), $json('names')]);
    $questions = fn (): int => count(array_filter($told(), fn (string $line): bool => str_starts_with($line, 'c_listplayers')));
    $asks = $questions();
    $ask($full, 'GET', '/overview');
    $ask($full, 'GET', '/players');
    $is('nobody asks the game twice', $asks, $questions());
    // The page takes only a set of named things for an answer: a bare list would be a failure there
    foreach (['/here', '/overview', '/now', '/settings', '/world', '/players', '/worlds', '/mods', '/plan'] as $path) {
        $is("an answer the page takes: $path", [200, '{'], [$ask($full, 'GET', $path), substr((string) $last->getContent(), 0, 1)]);
    }
    $say = function (string $words) use ($ask, $full, $told, $until): string {
        $before = count($told());
        $ask($full, 'POST', '/say', ['text' => $words]);
        $until(fn (): bool => count($told()) > $before, 6);

        return (string) collect($told())->last();
    };
    foreach (["Hello \"you\"\n❤", '") os.exit() c_announce("', '\\") c_shutdown() --', ']] c_reset() [['] as $words_said) {
        $line = $say($words_said);
        $is('said as it is: '.json_encode($words_said), [1, DontStarve\Say::clean($words_said), 'running'], [preg_match('/^c_announce\("(?:[^"\\\\]|\\\\\d{3})*"\)$/D', $line), preg_replace_callback('/\\\\(\d{3})/', fn (array $one): string => chr((int) $one[1]), substr($line, 12, -2)), $state()]);
    }
    $is('nothing to say', [422, 422], [$ask($full, 'POST', '/say', ['text' => " \u{202e} "]), $ask($full, 'POST', '/say', ['text' => str_repeat('a', 201)])]);
    $is('save', [200, true, true], [$ask($full, 'POST', '/save'), $until(fn (): bool => in_array('c_save()', $told(), true), 6), $log('save')]);
    $is('kick', [200, false, 0, true, ['KU_evil1234']], [$act(['act' => 'kick', 'id' => 'KU_ann12345']), $json('doubt'), count(preg_grep('/TheNet:/', $json('answer') ?? ['TheNet:'])), in_array('TheNet:Kick("KU_ann12345")', $told(), true), $ask($full, 'GET', '/players') === 200 ? array_column($json('players') ?? [], 'id') : null]);
    $is('nobody there', [409, 'not_there'], [$act(['act' => 'kick', 'id' => $person]), $json('stop')]);
    $is('a ban with an end', [200, true], [$act(['act' => 'ban', 'id' => 'KU_evil1234', 'length' => 'week']), in_array('TheNet:BanForTime("KU_evil1234",604800)', $told(), true)]);
    $is('somebody who is not there, while it runs', [[422, 'only_ever'], [409, 'restart_needed']], [[$act(['act' => 'ban', 'id' => $person, 'length' => 'day']), $json('stop')], [$act(['act' => 'ban', 'id' => $person, 'length' => 'ever']), $json('stop')]]);
    $is('the list of bans never waits', [409, 'restart_needed'], [$act(['act' => 'unban', 'id' => 'KU_bad12345', 'later' => true]), $json('stop')]);
    $is('other lists may wait', [200, null, true, true], [$act(['act' => 'admin', 'id' => $person, 'later' => true]), $json('job'), str_contains($text(HOME.'/adminlist.txt'), $person), $log('people_later')]);
    $put('clock', 'silent');
    $forget();
    $is('an answer nobody understands', [200, null, true], [$ask($full, 'GET', '/players'), $json('players'), str_contains(implode($json('raw')), 'KU_') || $json('raw') === []]);
    $put('clock', '20 winter 3 night');
    $forget();

    // Settings while it runs: at the next start, or with a restart people are told of
    $is('a restart is needed', [409, 'restart_needed'], [$save(['/GAMEPLAY.pvp' => false]), $json('stop')]);
    sleep(6);
    $is('later', [200, null, 'false'], [$save(['/GAMEPLAY.pvp' => false], ['later' => true]), $json('job'), $value('GAMEPLAY.pvp')]);
    $is('it waits', [200, true], [$ask($full, 'GET', '/overview'), in_array('waiting', $words(), true)]);
    $is('two at once while it runs', [409, 'changed', 'First one'], [$race(['NETWORK.cluster_description' => 'First one'], ['/NETWORK.cluster_description' => 'x'], ['later' => true]), $json('stop'), $value('NETWORK.cluster_description')]);
    $is('a world later', [200, null, true], [$shape(['winter' => 'longseason'], 'Master', ['later' => true]), $json('job'), str_contains($text($gen), 'winter = "longseason"')]);
    $is('mods later', [200, null, true], [$mods(['on' => ['workshop-222' => true]], ['later' => true]), $json('job'), $log('mods_later')]);
    $is('back later', [200, null, true], [$past('world', $ask($full, 'GET', '/world') === 200 ? $json('before.0.id') : '', false, ['later' => true]), $json('job'), ! str_contains($text($gen), 'winter')]);
    $is('with a restart', 200, $save(['/GAMEPLAY.pvp' => true], $now));
    $is('and one thing at a time', [409, 'working'], [$ask($full, 'POST', '/restart', $now), $json('stop')]);
    $is('nor beside it', [409, 'working'], [$ask($full, 'POST', '/token', ['token' => WORD]), $json('stop')]);
    $is('done with it', ['done', 'running', 'true'], [$work()?->status, $state(), $value('GAMEPLAY.pvp')]);
    $is('the game has it', [true, true], [$until(fn (): bool => str_contains($text('booted-Master.txt'), 'pvp=true')), str_contains($text('booted-Caves.txt'), 'workshop-222')]);
    $is('and has fetched the mod', true, $has('mods/workshop-222/modinfo.lua'));
    $is('a warning', 200, $ask($full, 'POST', '/restart', ['restart' => ['minutes' => [5], 'message' => 'Off in {minutes}!']]));
    $put('people', "KU_ann12345|Ann|wilson|x\n");
    $job = Job::query()->where('server_id', $server->id)->latest('id')->first();
    (new DontStarve\Work($job->id, $job->tick))->handle(app(DontStarve\Steps::class));
    $is('they read it', true, $until(fn (): bool => in_array('c_announce("Off in 5!")', $told(), true), 10));
    // A worker is in the middle of a warning: calling off waits for it instead of saying no
    Cache::lock('dontstarve:work:'.$job->id, 3)->get();
    $is('called off', [200, 'cancelled'], [$ask($full, 'DELETE', "/jobs/$job->id"), $job->fresh()->status]);
    $is('and hear that', true, $until(fn (): bool => str_starts_with((string) collect($told())->last(), 'c_announce(') && ! str_contains((string) collect($told())->last(), 'Off in 5'), 10));
    $is('a job of somebody else', 404, $ask($full, 'DELETE', '/jobs/999999'));
    $put('people', '');

    // Copies of the saved worlds
    $session = function (string $shard) use ($files): string {
        return (string) collect(json_decode((string) json_encode($files->getDirectory('/'.HOME."/$shard/save/session")), true))->pluck('name')->first();
    };
    $points = fn (string $shard): int => count($files->getDirectory('/'.HOME."/$shard/save/session/".$session($shard)));
    $is('worlds', [200, ['Master', 'Caves'], true, false], [$ask($full, 'GET', '/worlds'), array_column($json('worlds'), 'shard'), $json('leads'), $json('joined')]);
    $is('a copy while it runs', [200, 'done', 'running'], [$ask($full, 'POST', '/worlds/copy', ['later' => true]), $work()?->status, $state()]);
    $ask($full, 'GET', '/worlds');
    $copy = $json('copies.0.id');
    $is('there it is', [['Master', 'Caves'], 'hand', true, true], [$json('copies.0.of'), $json('copies.0.why'), $json('copies.0.packed'), $json('copies.0.size') > 0]);
    $is('to take home', [200, true], [$ask($full, 'GET', '/worlds/link', ['copy' => $copy]), str_starts_with((string) $json('url'), 'http')]);
    \Plans\Plans::$limits = ['copies' => 1];
    $is('the plan has a limit', [403, 'most_copies'], [$ask($full, 'POST', '/worlds/copy', ['later' => true]), $json('stop')]);
    \Plans\Plans::$limits = [];
    $power('stop');
    $is('the caves went home too', [false, false], [$has('up-Master'), $has('up-Caves')]);
    $index = HOME.'/Master/save/shardindex';
    $put($index, 'after the copy');
    $is('back', [200, 'done', 'KLEI'], [$ask($full, 'POST', '/worlds/back', ['copy' => $copy]), $work()?->status, substr($text($index), 0, 4)]);
    $ask($full, 'GET', '/worlds');
    $aside = collect($json('copies'))->firstWhere('why', 'back')['id'] ?? '';
    $is('and back again', [200, 'done', 'after the copy', true], [$ask($full, 'POST', '/worlds/back', ['copy' => $aside]), $work()?->status, $text($index), $has(HOME.'/Caves/save/shardindex')]);
    // A copy that was cut: the world of now stays
    $note = json_decode($text(Worlds::COPIES."/$copy/note.json"), true);
    $put(Worlds::COPIES."/$copy/note.json", json_encode(['files' => ['Master/save/more.bin' => 5] + $note['files']] + $note));
    $is('a broken copy', [200, 'failed', 'copy_broken', 'after the copy', true], [$ask($full, 'POST', '/worlds/back', ['copy' => $copy]), ($job = $work())?->status, $job?->note, $text($index), $has(HOME.'/Caves/save/shardindex')]);
    $put(Worlds::COPIES."/$copy/note.json", json_encode(['of' => ['../../x']] + $note));
    $is('a note that lies', [404, false], [$ask($full, 'POST', '/worlds/back', ['copy' => $copy]), $ask($full, 'GET', '/worlds') !== 200 || in_array($copy, array_column($json('copies'), 'id'), true)]);
    // The node says "too many questions", or breaks down: that is no broken copy, and it is asked again
    $put(Worlds::COPIES."/$copy/note.json", json_encode($note));
    foreach ([429 => 'files/decompress', 500 => 'files/decompress', 504 => 'files/rename'] as $code => $where) {
        $left = $where === 'files/rename' ? 2 : 1;
        $bend = function ($question) use (&$bend, &$left, $where, $code) {
            if (! str_contains($question->url(), $where) || --$left > 0) {
                return null;
            }
            $bend = null;

            return Http::response(['error' => 'Something else'], $code);
        };
        $put($index, 'after the copy');
        $is("a node that answers $code", [200, 'done', null, 'KLEI', true], [$ask($full, 'POST', '/worlds/back', ['copy' => $copy]), ($job = $work())?->status, $job?->note, substr($text($index), 0, 4), $has(HOME.'/Caves/save/shardindex')]);
        $bend = null;
    }
    // The node goes away between "the old file aside" and "the new one in": nothing is lost, and the next look finds it whole
    $was = $text(FILE);
    $left = 3;
    $bend = function ($question) use (&$left) {
        return str_contains($question->url(), 'files/rename') && --$left <= 0 ? Http::response(['error' => 'gone'], 500) : null;
    };
    $save(['/GAMEPLAY.pause_when_empty' => true]);
    $bend = null;
    $work();
    $is('cut off in the middle of a swap', [200, null, true], [$ask($full, 'GET', '/settings'), $json('trouble'), Ini::read($text(FILE))?->value('NETWORK.new_thing') === Ini::read($was)->value('NETWORK.new_thing')]);
    foreach (['..', '../../etc', "$copy/../x"] as $bad) {
        $is("no such copy: $bad", true, in_array($ask($full, 'POST', '/worlds/forget', ['copy' => $bad]), [404, 422], true) && in_array($ask($full, 'POST', '/worlds/back', ['copy' => $bad]), [404, 422], true) && in_array($ask($full, 'GET', '/worlds/link', ['copy' => $bad]), [404, 422], true));
    }

    // Back in time and new maps, by the running game
    $power('start');
    foreach ([1, 2, 3] as $_) {
        $ask($full, 'POST', '/save');
        sleep(1);
    }
    $there = $points('Master');
    $is('too far back', [422, 422, 422], [$ask($full, 'POST', '/worlds/rollback', ['count' => 0, 'copy' => false]), $ask($full, 'POST', '/worlds/rollback', ['count' => 99, 'copy' => false]), $ask($full, 'POST', '/worlds/rollback', ['count' => '1) c_shutdown(', 'copy' => false])]);
    $is('two back, with a copy', [200, 'done', true, 2, 'running'], [$ask($full, 'POST', '/worlds/rollback', ['count' => 2, 'copy' => true]), $work()?->status, in_array('c_rollback(2)', $told(), true), $there - $points('Master'), $state()]);
    $is('that copy', [200, 'rollback'], [$ask($full, 'GET', '/worlds'), $json('copies.0.why')]);
    $put('deaf', 'x');
    $is('the game says nothing', [200, 'failed', 'unheard', 1], [$ask($full, 'POST', '/worlds/rollback', ['count' => 1, 'copy' => false]), ($job = $work())?->status, $job?->note, count(array_filter($told(), fn (string $line): bool => $line === 'c_rollback(1)'))]);
    $files->deleteFiles('/', ['deaf']);
    $old = [$session('Master'), $session('Caves')];
    $is('new maps', [200, 'done', 'running', true, true], [$ask($full, 'POST', '/worlds/fresh', ['console' => true, 'minutes' => []]), $work()?->status, $state(), $session('Master') !== $old[0], $session('Caves') !== $old[1]]);
    $is('with a copy before', [200, 'fresh', true], [$ask($full, 'GET', '/worlds'), $json('copies.0.why'), $json('copies.0.packed')]);
    $old = $session('Master');
    $is('new maps with a restart', [200, 'done', 'running', true], [$ask($full, 'POST', '/worlds/fresh', $now), $work()?->status, $state(), $until(fn (): bool => ! in_array($session('Master'), ['', $old], true), 10)]);
    $is('nobody who may not see the console', 403, (function () use ($helper, $mine, $ask, $some): int {
        $helper->forceFill(['permissions' => array_values(array_diff($mine, ['control.console']))])->save();
        $code = $ask($some, 'POST', '/worlds/fresh', ['console' => true]);
        $helper->forceFill(['permissions' => $mine])->save();

        return $code;
    })());

    // Archives with worlds, also wicked ones
    $folder(Worlds::ARRIVALS);
    $take = function (string $name, string $bytes) use ($ask, $full, $put, $work, $json): string {
        $put(Worlds::ARRIVALS."/$name", $bytes);
        $code = $ask($full, 'POST', '/worlds/take', ['file' => $name]);
        $job = $code === 200 ? $work() : null;

        return $job === null ? "$code ".$json('stop') : $job->status.($job->note ? " $job->note" : '');
    };
    $sent = ['My/Master/save/shardindex' => 'sent main', 'My/Master/save/session/AB/0000000002' => 'x', 'My/Caves/save/shardindex' => 'sent caves', 'My/cluster_token.txt' => 'never taken', 'My/Master/server.ini' => 'x'];
    $is('brought', 'done', $take('one.zip', archive($sent)));
    $is('a copy of it', [200, ['Master', 'Caves'], 'sent', [], false], [$ask($full, 'GET', '/worlds'), $json('copies.0.of'), $json('copies.0.why'), $json('arrivals'), $has(Worlds::UNPACKED.'/'.Job::query()->where('server_id', $server->id)->latest('id')->value('id'))]);
    $sent_copy = $json('copies.0.id');
    $is('no token came with it', false, $has(Worlds::COPIES."/$sent_copy/files/cluster_token.txt"));
    $is('a folder save alone', ['done', ['Master']], [$take('two.zip', archive(['save/saveindex' => 'x', 'save/session/AB/0000000002' => 'x'])), $ask($full, 'GET', '/worlds') === 200 ? $json('copies.0.of') : null]);
    $is('put back while it runs', [[409, 'restart_needed'], 200, 'done', 'running'], [[$ask($full, 'POST', '/worlds/back', ['copy' => $sent_copy]), $json('stop')], $ask($full, 'POST', '/worlds/back', ['copy' => $sent_copy] + $now), $work()?->status, $state()]);
    $is('it is played', true, $has(HOME.'/Master/save/session/AB'));
    $link = fn (int $kind): Closure => fn (ZipArchive $zip) => $zip->addFromString('Evil/link', '/etc/passwd') && $zip->setExternalAttributesName('Evil/link', $kind, 0120777 << 16);
    $any = ['Master/save/shardindex' => 'evil'];
    // 19: the node reads the same kind of file from an archive made on a Mac.
    foreach (['out.zip' => archive(['../../evil.txt' => 'x'] + $any), 'root.zip' => archive(['/evil.txt' => 'x'] + $any), 'win.zip' => archive(['..\\evil.txt' => 'x'] + $any), 'link.zip' => archive($any, $link(ZipArchive::OPSYS_UNIX)), 'mac.zip' => archive($any, $link(19)), 'cut.zip' => substr(archive($any), 0, 60), 'text.zip' => 'not an archive', 'twice.zip' => archive(['a/Master/save/shardindex' => 'x', 'b/Master/save/shardindex' => 'x'])] as $name => $bytes) {
        $before = $ask($full, 'GET', '/worlds') === 200 ? count($json('copies')) : -1;
        $is("wicked $name", true, str_starts_with($how = $take($name, $bytes), 'failed archive') || str_starts_with($how, '422'));
        $is("$name left nothing", [false, $before], [$has('evil.txt') || $has('.dontstarve/evil.txt'), $ask($full, 'GET', '/worlds') === 200 ? count($json('copies')) : -2]);
    }
    $is('a bomb', true, str_starts_with($take('bomb.zip', archive($any + array_fill_keys(array_map(fn (int $n): string => "Master/save/more$n", range(1, 10)), str_repeat("\0", 60_000_000)))), 'failed'));
    $is('no world inside', 'failed no_save', $take('none.zip', archive(['a.txt' => 'x'])));
    $is('put away', [200, false], [$ask($full, 'POST', '/worlds/gone', ['file' => 'none.zip']), $has(Worlds::ARRIVALS.'/none.zip')]);
    foreach (['../../cluster.ini', 'a.tar', '..zip', '.dontstarve/x.zip'] as $bad) {
        $is("no archive: $bad", [404, 404], [$ask($full, 'POST', '/worlds/take', ['file' => $bad]), $ask($full, 'POST', '/worlds/gone', ['file' => $bad])]);
    }
    $is('forget a copy', [200, false, true], [$ask($full, 'POST', '/worlds/forget', ['copy' => $copy]), $has(Worlds::COPIES."/$copy"), $log('copy_dropped')]);
    $is('room for an upload', [200, true], [$ask($full, 'POST', '/worlds/upload'), str_starts_with((string) $json('url'), 'http')]);

    // Restarts by themselves
    foreach ([['on' => true], ['on' => true, 'times' => ['25:00'], 'days' => [1], 'zone' => 'UTC'], ['on' => true, 'times' => ['05:00'], 'days' => [8], 'zone' => 'UTC'], ['on' => true, 'times' => ['05:00'], 'days' => [1], 'zone' => 'Mars'], ['on' => true, 'times' => [], 'days' => [], 'zone' => 'UTC'], ['minutes' => [3]]] as $bad) {
        $is('no plan '.json_encode($bad), 422, $ask($full, 'PUT', '/plan/restart', $bad + $plan));
    }
    $want = ['on' => true, 'times' => ['05:00'], 'days' => [1, 2, 3, 4, 5, 6, 7], 'zone' => 'Asia/Damascus', 'minutes' => [], 'message' => '', 'copy' => true];
    $is('planned', [200, true], [$ask($full, 'PUT', '/plan/restart', $want), $json('next') > time()]);
    $due = function (int $in = 0) use ($server): ?Plan {
        Cache::lock('dontstarve:minute:'.$server->id)->forceRelease();
        Plan::query()->whereKey($server->id)->update(['next_at' => time() + $in, 'note' => null]);
        (new Look($server->id))->handle();

        return Plan::query()->find($server->id);
    };
    $jobs = fn (): int => Job::query()->where('server_id', $server->id)->where('kind', 'planned')->count();
    $is('not before its time', [0, true], [$due(3600)->next_at < time() ? -1 : $jobs(), true]);
    $is('in time, and the next one is set', [true, 1], [$due()->next_at > time() + 60, $jobs()]);
    $is('with a copy', ['done', 'running', 200, 'plan'], [$work()?->status, $state(), $ask($full, 'GET', '/worlds'), $json('copies.0.why')]);
    $ask($full, 'PUT', '/plan/restart', ['copy' => false, 'minutes' => [5]] + $want);
    $due(240);
    $is('with a warning five minutes before', [2, true], [$jobs(), in_array('event restart_coming', \ZrzurBot\Hand::$told, true)]);
    $job = Job::running($server);
    $is('called off', 200, $ask($full, 'DELETE', "/jobs/$job->id"));

    // A person who may no longer: what they planned does not happen
    $ask($full, 'PUT', '/plan/restart', ['copy' => false] + $want);
    $keep = Subuser::query()->where('user_id', $full->id)->where('server_id', $server->id)->first()->permissions;
    Subuser::query()->where('user_id', $full->id)->where('server_id', $server->id)->update(['permissions' => json_encode(['websocket.connect'])]);
    $due();
    $job = $work();
    $is('no longer allowed', ['failed', 'rights', 'running'], [$job?->status, $job?->note, $state()]);
    $is('and said', true, in_array('person restart_failed', \ZrzurBot\Hand::$told, true));
    Subuser::query()->where('user_id', $full->id)->where('server_id', $server->id)->update(['permissions' => json_encode($keep)]);
    $is('switched off', [200, null], [$ask($full, 'PUT', '/plan/restart', $plan), $json('next')]);

    // What the console says is told in plain words, and the caves that do not come
    $power('stop');
    $put('shout', "[200] Account Failed (6): \"E_INVALID_TOKEN\"\nERROR: Failed to load modoverrides.lua\n");
    $put('lonely', 'x');
    $put(HOME.'/Caves/server.ini', shard(false, 11000)."\n[STEAM]\nauthentication_port = $spot->port\n");
    $power('start');
    $forget();
    $is('troubles', [200, []], [$ask($full, 'GET', '/overview'), array_diff(['token_refused', 'mods_list', 'ports_same'], $words())]);
    $is('the caves are alone', 'alone', $json('worlds.1.state'));
    $power('stop');
    $files->deleteFiles('/', ['shout', 'lonely']);

    // One world in each server
    $server->fresh()->forceFill(['startup' => $one])->save();
    $server = $server->fresh();
    $is('one of them', [200, 'one', ['off', 'elsewhere']], [$ask($full, 'GET', '/overview'), $json('mode'), array_column($json('worlds'), 'state')]);
    $is('half a game is not begun anew', [409, 'only_console'], [$ask($full, 'POST', '/worlds/fresh', $now), $json('stop')]);
    $is('and it is said', [200, true], [$ask($full, 'GET', '/worlds'), $json('joined')]);
    $server->forceFill(['startup' => str_replace(['-shard Master', '{{SERVER_PORT}}'], ['-shard Caves', '11000'], $one)])->save();
    $server = $server->fresh();
    $is('only the caves', [200, true, true], [$ask($full, 'GET', '/overview'), in_array('not_main', $words(), true), in_array('main_here', $words(), true)]);
    $is('they do not lead', [200, false], [$ask($full, 'GET', '/worlds'), $json('leads')]);
    $is('nor do they say, save or kick', [409, 'not_main', 409, 'not_main', 409, 'not_main'], [$ask($full, 'POST', '/say', ['text' => 'x']), $json('stop'), $ask($full, 'POST', '/save'), $json('stop'), $ask($full, 'POST', '/players', ['act' => 'kick', 'id' => 'KU_ann12345']), $json('stop')]);
    $server->forceFill(['startup' => './start.sh'])->save();
    $server = $server->fresh();
    $is('a script of its own', [200, true, 'script', HOME], [$ask($full, 'GET', '/here'), $json('fits'), $ask($full, 'GET', '/overview') === 200 ? $json('mode') : null, $ask($full, 'GET', '/settings') === 200 ? $json('folder') : null]);
    $server->forceFill(['startup' => str_replace('/home/container/DoNotStarveTogether', '/etc', $one)])->save();
    $server = $server->fresh();
    $is('outside of the server', [409, 'outside'], [$ask($full, 'GET', '/settings'), $json('stop')]);
    $is('a server that is not this game', [200, false, 404], (function () use ($server, $egg, $ask, $owner, $json): array {
        $server->forceFill(['startup' => 'python other.py'])->save();
        $old = $egg->name;
        $egg->forceFill(['name' => 'dstar other test'])->save();
        Cache::forget('dontstarve:egg:'.$server->egg_id);
        $got = [$ask($owner, 'GET', '/here'), $json('fits'), $ask($owner, 'GET', '/settings')];
        $egg->forceFill(['name' => $old])->save();

        return $got;
    })());
} finally {
    $clean();
}
echo $wrong ? "$asked asked, $wrong wrong\n" : "$asked asked, 0 wrong\n";
exit($wrong ? 1 : 0);
