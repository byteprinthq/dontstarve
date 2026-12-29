<?php

// What needs no server: the settings files, Lua that is read and never run, lists of people, start commands, answers of the game, Steam, times.
// tests/run.sh runs it inside the panel.
declare(strict_types=1);

use DontStarve\Bound;
use DontStarve\Checks;
use DontStarve\Facts;
use DontStarve\Game;
use DontStarve\Ini;
use DontStarve\Lua;
use DontStarve\Mods;
use DontStarve\Options;
use DontStarve\Other;
use DontStarve\Outside;
use DontStarve\People;
use DontStarve\Place;
use DontStarve\Plan;
use DontStarve\Refused;
use DontStarve\Say;
use DontStarve\Workshop;
use DontStarve\Worlds;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'DontStarve\\') && is_file($file = __DIR__.'/../php/'.substr($class, 11).'.php')) {
        require $file;
    }
}, true, true);
require __DIR__.'/made.php';

$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ".var_export($want, true).', got '.var_export($got, true)."\n";
    }
};
$stop = function (callable $do): ?string {
    try {
        $do();
    } catch (Refused $problem) {
        return $problem->getMessage();
    }

    return null;
};

// cluster.ini
$text = cluster();
$read = Ini::read($text);
$is('a value', ['My world', '= both =', 'survival', null], [$read->value('NETWORK.cluster_name'), $read->value('NETWORK.cluster_description'), $read->value('GAMEPLAY.game_mode'), $read->value('NETWORK.unheard')]);
$is('unchanged', [$text, $text], [$read->with([])->text, $read->with(['NETWORK.cluster_name' => 'My world'])->text]);
$new = $read->with(['NETWORK.cluster_name' => 'A "b" [c] ; $1 \\1 ü 你', 'GAMEPLAY.pvp' => 'true', 'NETWORK.tick_rate' => '30', 'STEAM.steam_group_id' => '5']);
$is('hard words', ['A "b" [c] ; $1 \\1 ü 你', 'true', '30', '5', 'as it is'], array_map($new->value(...), ['NETWORK.cluster_name', 'GAMEPLAY.pvp', 'NETWORK.tick_rate', 'STEAM.steam_group_id', 'NETWORK.new_thing']));
$is('the rest stays letter for letter', true, str_starts_with($new->text, "; made by the installer\r\n[GAMEPLAY]\r\ngame_mode = survival\r\nmax_players = 16\r\npvp = true\r\n\r\n[NETWORK]\r\n"));
$is('a new line stands in its section', true, str_contains($new->text, "new_secret = hidden-too\r\ntick_rate = 30\r\n\r\n[MISC]"));
$is('a new section', true, str_ends_with($new->text, "\r\n[STEAM]\r\nsteam_group_id = 5\r\n"));
$is('from nothing', "[GAMEPLAY]\npvp = true\n", Ini::read('')->with(['GAMEPLAY.pvp' => 'true'])->text);
$is('without an end of line', "[A]\nb = 1\nc = 2\n", Ini::read("[A]\nb = 1")->with(['A.c' => '2'])->text);
$is('emptied and filled', ['', "[NETWORK]\ncluster_password =x\n"], [Ini::read("[NETWORK]\ncluster_password =\n")->value('NETWORK.cluster_password'), Ini::read("[NETWORK]\ncluster_password =\n")->with(['NETWORK.cluster_password' => 'x'])->text]);
$is('no two lines', ['value', 'value'], [$stop(fn () => $read->with(['GAMEPLAY.pvp' => "true\n[X]"])), $stop(fn () => $read->with(['GAMEPLAY.pvp' => ' x']))]);
$is('no settings file', [null, null, null, null], [Ini::read("[A]\nhello"), Ini::read("a\0"), Ini::read("\xff\xfe"), Ini::read(str_repeat('a=1'."\n", 60_000))]);
$is('kinds', ['secret', 'secret', 'choice', 'whole', 'switch', 'switch', 'text'], [Facts::kind('NETWORK.cluster_password', ''), Facts::kind('NETWORK.my_token', 'x'), Facts::kind('GAMEPLAY.game_mode', ''), Facts::kind('GAMEPLAY.max_players', '6'), Facts::kind('GAMEPLAY.pvp', ''), Facts::kind('X.y', 'true'), Facts::kind('X.y', 'z')]);

// Lua: read, never run
$page = Lua::page(WORLDGEN);
$is('read', [true, 'default', 'longseason', 'other'], [Lua::find($page, ['override_enabled'])['value'], Lua::find($page, ['overrides', 'day'])['value'], Lua::find($page, ['overrides', 'autumn'])['value'], Lua::find($page, ['overrides', 'season_start'])['type']]);
$is('one word is changed, nothing else', str_replace('"default",   --', '"longday",   --', WORLDGEN), Lua::set(WORLDGEN, ['overrides', 'day'], 'longday'));
$is('other quotes', str_replace("'longseason'", '"noseason"', WORLDGEN), Lua::set(WORLDGEN, ['overrides', 'autumn'], 'noseason'));
$is('a new one', str_replace("{ 1 }),\n", "{ 1 }),\n        winter = \"random\",\n", WORLDGEN), Lua::set(WORLDGEN, ['overrides', 'winter'], 'random'));
$is('taken away', str_replace("        ['autumn'] = 'longseason',\n", '', WORLDGEN), Lua::drop(WORLDGEN, ['overrides', 'autumn']));
$is('what is worked out is not touched', 'lua_value', $stop(fn () => Lua::set(WORLDGEN, ['overrides', 'season_start'], 'x')));
$is('nor is a table', 'lua_value', $stop(fn () => Lua::set(WORLDGEN, ['overrides'], 'x')));
$is('with the tables above it', 'return { ["workshop-1"] = { configuration_options = { size = 2.5 } } }', Lua::set('return {}', ['workshop-1', 'configuration_options', 'size'], 2.5));
$is('a comma where it was missing', "return {\n  a = 1, -- one\n  b = true,\n}", Lua::set("return {\n  a = 1 -- one\n}", ['b'], true));
$is('in one line', 'return { a = 1, b = false }', Lua::set('return { a = 1 }', ['b'], false));
$is('only a comment inside', "return {\n-- none\n    a = 1,\n}", Lua::set("return {\n-- none\n}", ['a'], 1));
$is('lines of Windows', "return {\r\n  a = 1,\r\n  b = 2,\r\n}\r\n", Lua::set("return {\r\n  a = 1,\r\n}\r\n", ['b'], 2));
$is('hard keys', [true, true, true], [str_contains(Lua::set('return {}', ['end'], 1), '["end"] = 1'), str_contains(Lua::set('return {}', ['a b"]'], 1), '['.Lua::quote('a b"]').'] = 1'), str_contains(Lua::set('return {}', ['"12"'], 1), '["12"] = 1')]);
$is('the last one counts', ['two', 'return { a = "one", a = "x" }'], [Lua::find(Lua::page('return { a = "one", a = "two" }'), ['a'])['value'], Lua::set('return { a = "one", a = "two" }', ['a'], 'x')]);
$is('strings', ["a\"b\nc", 'x', "l\n", 'A'], array_map(fn (string $one): mixed => Lua::find(Lua::page("return { a = $one }"), ['a'])['value'], ['"a\\"b\\nc"', "'x'", "[==[\nl\n]==]", '"\\65"']));
$is('numbers', [255, -3, 0.5, 1000.0, 'other', 'other'], array_map(fn (string $one): mixed => ($found = Lua::find(Lua::page("return { a = $one }"), ['a']))['type'] === 'other' ? 'other' : $found['value'], ['0xff', '- 3', '.5', '1e3', '1 + 2', '2 * x']));
foreach (['a program' => 'local a = 1 return { a = a }', 'a function' => 'return function() end', 'more behind' => 'return { } os.exit()', 'cut' => 'return { a = ', 'a string without an end' => 'return { a = "x', 'nothing' => '', 'no letters' => "return { a = \"\xff\" }", 'too deep' => 'return '.str_repeat('{', 60).str_repeat('}', 60), 'a computed key' => 'return { [x] = 1 }'] as $name => $bad) {
    $is("no page: $name", [null, 'lua'], [Lua::page($bad), $stop(fn () => Lua::set($bad, ['a'], 1))]);
}
$is('two without a comma are not touched', 'lua_value', $stop(fn () => Lua::set('return { a = 1 b = 2 }', ['a'], 3)));
$is('functions inside are stepped over', ['other', 1], [Lua::find($some = Lua::page('return { f = function(a) if a then return "}" end end, b = 1, }'), ['f'])['type'], Lua::find($some, ['b'])['value']]);
foreach (['"); os.exit() --', "a\nb", '\\"', ']]', "x\0y", "'", '\\', '%s ü 你'] as $bad) {
    $quoted = Lua::quote($bad);
    $is('nothing breaks out: '.json_encode($bad), [1, $bad], [preg_match('/^"(?:[^"\\\\\n\r\[\]\']|\\\\\d{3})*"$/D', $quoted), Lua::find(Lua::page("return { a = $quoted }"), ['a'])['value']]);
}
$held = Lua::values(WORLDGEN);
$is('values', ['true', 'SURVIVAL_TOGETHER', 'default'], [$held['override_enabled'], $held['settings_preset'], $held['overrides.day']]);

// modinfo.lua
$info = Lua::globals(MODINFO);
$is('of a mod', ['Bigger "Bags"', '1.2.3', 'Somebody', true], [$info['name'] ?? null, $info['version'] ?? null, $info['author'] ?? null, $info['all_clients_require_mod'] ?? null]);
$is('its options', ['', 'size', 'night', 'key'], array_column($info['configuration_options'] ?? [], 'name'));
$is('a list with a name of its own', [1, 2.5], array_column(array_values($info['configuration_options'][2]['options'] ?? []), 'data'));
$is('what is worked out', true, ($info['configuration_options'][4]['options'] ?? null) instanceof Other);
$is('names of others are not taken', false, array_key_exists('sizes', $info) || array_key_exists('n', $info));
foreach (["\0", 'name = ', str_repeat('(', 5000), 'end end end name = "x"', "name = 'a", str_repeat('x = {', 3000)] as $n => $odd) {
    $is("odd modinfo $n does no harm", true, is_array(Lua::globals($odd)));
}

// dedicated_server_mods_setup.lua
$setup = "-- ServerModSetup(\"1\")\n--[[ ServerModSetup(\"2\") ]]\nServerModSetup(\"350811795\")\n\tServerModSetup('378160973') -- names\nServerModCollectionSetup(\"379114180\")\nprint(\"ServerModSetup('3')\")\n";
$is('calls', ['mods' => ['350811795', '378160973'], 'collections' => ['379114180']], Lua::calls($setup));
$is('one more', $setup."ServerModSetup(\"5\")\n", Lua::call($setup, '5', true));
$is('there already', $setup, Lua::call($setup, '378160973', true));
$is('one less', str_replace("ServerModSetup(\"350811795\")\n", '', $setup), Lua::call($setup, '350811795', false));
$is('its note stays', true, str_contains(Lua::call($setup, '378160973', false), '-- names'));

// Which worlds a start command runs
$usual = 'cd bin64 && coproc caves ( ./'.Place::PROGRAM.'_x64 -bind_ip 0.0.0.0 -port 11000 -persistent_storage_root /home/container/DoNotStarveTogether -conf_dir config -cluster server -players {{MAX_PLAYERS}} -shard Caves 2>&1 | sed -u \'s/^/[ CAVES ] /\' >&2 ); caves_pid=$caves_PID; ./'.Place::PROGRAM.'_x64 -bind_ip 0.0.0.0 -port {{SERVER_PORT}} -persistent_storage_root /home/container/DoNotStarveTogether -conf_dir config -cluster server -players {{MAX_PLAYERS}} -shard Master 2>&1 | sed -u \'s/^/[ MASTER ] /\' >&2; echo \'c_shutdown()\' >&"${caves[1]}"; wait "$caves_pid"';
$found = Place::commands($usual);
$is('both', [['Caves', true, 'bin64'], ['Master', false, 'bin64']], array_map(fn (array $one): array => [$one['options']['shard'] ?? '', $one['behind'], $one['in']], $found));
$is('its options', ['/home/container/DoNotStarveTogether', 'config', 'server', '{{MAX_PLAYERS}}', '11000'], array_map(fn (string $name): string => $found[0]['options'][$name] ?? '', ['persistent_storage_root', 'conf_dir', 'cluster', 'players', 'port']));
$is('one', [[['persistent_storage_root' => '/home/container/', 'backup_log_count' => '0'], false]], array_map(fn (array $one): array => [$one['options'], $one['behind']], Place::commands('./'.Place::PROGRAM.' -persistent_storage_root /home/container/ -backup_log_count 0')));
$is('sent to the background', [true, false], array_column(Place::commands('./'.Place::PROGRAM.' -shard Caves > /dev/null 2>&1 & ./'.Place::PROGRAM.' -shard Master'), 'behind'));
$is('quotes', 'My shard', Place::commands('"./'.Place::PROGRAM.'" -shard "My shard" -console')[0]['options']['shard'] ?? null);
$is('a script of its own', [], Place::commands('./start.sh'));
$is('folders', ['a/b', 'data', 'x/save', '.klei', '', null, null, null, null], array_map(fn (string $one): ?string => Place::inside($one), ['./a/b/', '/home/container/data', '/mnt/server/x/save', '~/.klei', '.', '/etc', '../x', 'a/../../x', 'C:\\x']));
$is('our own folder is none', null, Place::inside('.dontstarve/x'));
$is('from where it was started', ['mods', 'bin64/x'], [Place::inside('../mods', 'bin64'), Place::inside('x', 'bin64')]);
$is('names of worlds', [true, true, false, false, false, false], array_map(Place::named(...), ['Master', 'Caves 2', '..', 'a/b', '', '.hidden']));
$is('what the egg writes', ['c/cluster.ini' => ['GAMEPLAY.max_players' => '{{MAX_PLAYERS}}', 'SHARD.shard_enabled' => 'true'], 'c/Master/server.ini' => ['NETWORK.server_port' => '{{SERVER_PORT}}']],
    Bound::written('{"c/cluster.ini":{"parser":"ini","find":{"GAMEPLAY.max_players":"{{server.build.env.MAX_PLAYERS}}","SHARD.shard_enabled":true}},"c/Master/server.ini":{"parser":"ini","find":{"NETWORK.server_port":"{{server.build.default.port}}"}},"x.json":{"parser":"json","find":{"a":"b"}}}'));

// What the console says
$lines = ['[ MASTER ] [00:01:02]: RemoteCommandInput: "c_listplayers() local s,n=1 print("blox".."ent",s)"', '[ MASTER ] [00:01:02]: *[1] (KU_abcd1234) Ann <wilson>', '[ MASTER ] [00:01:02]:  [2] (KU_efgh5678) <b> (KU_x) [9] <nil>', '[ CAVES ] [00:01:02]: something', "[ MASTER ] [00:01:02]: bloxent\t11\tautumn\t5\tday\t1"];
$look = Game::read($lines);
$is('who is on', [['id' => 'KU_abcd1234', 'name' => 'Ann', 'as' => 'wilson', 'admin' => true], ['id' => 'KU_efgh5678', 'name' => '<b> (KU_x) [9]', 'as' => '', 'admin' => false]], $look['players'] ?? null);
$is('the day', [12, 'autumn', 5, 'day', 1], [$look['day'], $look['season'], $look['left'], $look['phase'], $look['others']]);
$is('without the front', 3, Game::read(["bloxent\t2\twinter\t1\tnight\t0"])['day'] ?? null);
$is('printed by the version before', 3, Game::read(["byteprint\t2\twinter\t1\tnight\t0"])['day'] ?? null);
$is('our own question is nothing to read', ['x'], Game::answer(['print("blox".."ent",1)', 'print("byte".."print",1)', 'x']));
$is('the end is not there', null, Game::read(array_slice($lines, 0, 4)));
$is('said in the chat', [null, []], [Game::read(['[00:01:02]: [Say] (KU_a) Ann: bloxent 1 autumn 1 day 1']), Game::read(['[00:01:02]: [Say] (KU_a) X: *[1] (KU_abcd9999) Evil <wilson>', "bloxent\t1\tautumn\t1\tday\t1"])['players']]);
$is('nothing known', [null, null, null, null], array_slice(array_values(Game::read(["bloxent\tnil\tnil\tnil\tnil\t0"])), 1, 4));
$is('what a person reads', ['[00:00:01]: hello ... x'], Game::answer(['RemoteCommandInput: "x"', '[00:00:01]: hello 203.0.113.9 x', '  ']));
$is('doubt', [true, false], [Game::doubt(['[00:00:01]: [string "x"]:1: attempt to call a nil value']), Game::doubt(['[00:00:01]: fine'])]);
$is('troubles', ['token_refused' => '', 'port_taken' => '', 'mod_failed' => 'workshop-1 (Bags)', 'world_file' => 'worldgenoverride.lua'], Game::troubles(['[00:00:01]: [200] Account Failed (6): "E_INVALID_TOKEN"', '[ CAVES ] [00:00:01]: SOCKET_PORT_ALREADY_IN_USE', '[00:00:01]: Disabling workshop-1 (Bags) because it had an error.', '[00:00:01]: ERROR: Failed to load ../worldgenoverride.lua', '[00:00:02]: [Say] (KU_a) A: E_EXPIRED_TOKEN']));
$is('worlds that came and went', ['Caves' => false, 'Two' => true], Game::connected(['[00:00:01]: World 1(Caves) is now connected', '[00:00:02]: World 2(Two) is now connected', '[00:00:03]: World 1(Caves) is now disconnected', '[Say] World 3(X) is now connected']));

// As such files are met in public: written by the game, only comments, old Mac line ends, keys and conditions to be worked out
$own = "KLEI     1 return { override_enabled=true, overrides={ day=\"default\" } }";
$is('a file the game wrote', ['default', 'KLEI     1 return { override_enabled=true, overrides={ day="longday" } }'], [Lua::find(Lua::page($own), ['overrides', 'day'])['value'], Lua::set($own, ['overrides', 'day'], 'longday')]);
$is('one that is packed', null, Lua::page('KLEI     1DeJyrVkrLL1KyUlAqS8wpTVWqBQA='));
$is('only comments', [true, true, true, false, false], array_map(Lua::blank(...), ['', " -- return {}\n", "--[[ return\n{} ]]\n", 'return {}', '--[[ x']));
$is('begun behind comments', ["-- mine\nreturn {\n}\n", "return {\n}\n", 'return {}'], [Lua::begun('-- mine', "return {\n}\n"), Lua::begun(null, "return {\n}\n"), Lua::begun('return {}', "return {\n}\n")]);
$is('a comment ends at both signs', 'never', Lua::find(Lua::page("return { -- x\r day = 'never', }"), ['day'])['value'] ?? null);
$is('strings that hold signs', ['} --]] "', "a\nb", ']]', '\\'], array_values(Lua::plain(Lua::page("return { a = '} --]] \"', b = \"a\\\nb\", c = [==[]]]==], d = '\\\\' }"))));
$is('twice the same, the last counts', ['a' => 2], Lua::plain(Lua::page('return { a = 1, a = 2 }')));
$is('behind an elseif with a comparison', ['name' => 'A mod'], Lua::globals("local function f(x)\n if x == true then return 'a' elseif x == \"no\" then return 'b' elseif x then return 'c' end\nend\nname = 'A mod'\n"));
$is('behind a key that is worked out', [['x' => 1, 'y' => 2], 'A mod'], (function (): array {
    $all = Lua::globals("strings = { [zh] = 'a', [lang[\"]\"]] = 'b', ['x'] = 1, [\"y\"] = 2, ['a'..'b'] = 3 }\nname = 'A mod'\n");

    return [array_intersect_key($all['strings'], ['x' => 1, 'y' => 1]), $all['name']];
})());
$is('a file with such a key is not changed', null, Lua::page('return { [zh] = 1 }'));
$many = "return {\n".implode('', array_map(fn (int $n): string => "[\"workshop-$n\"]={ configuration_options={ ".str_repeat("a$n=1, ", 40).'}, enabled=true },'."\n", range(1, 150)))."}\n";
$from = microtime(true);
foreach (range(1, 150) as $n) {
    Lua::find(Lua::page($many), ["workshop-$n"]);
}
$is('a long list is read once', true, microtime(true) - $from < 5);

// Whatever a person writes stays one string of Lua
foreach (['"); c_shutdown() --', "'); x('", '\\"); x() --', '\\', ']] x [[', "\\\n", '$(id) `id`', "a\0b", '%s %d'] as $words) {
    $made = Lua::quote(Say::clean($words));
    $is('quoted '.json_encode($words), [1, Say::clean($words)], [preg_match('/^"(?:[^"\\\\\[\]\'\x00-\x1f]|\\\\\d{3})*"$/D', $made), Lua::plain(Lua::page("return { $made }"))[1]]);
}

// People
$list = "# friends\r\nKU_abcd1234\r\n\r\nOU_76561190000000001\r\nnot an id";
$is('ids', ['KU_abcd1234', 'OU_76561190000000001'], People::ids($list));
$is('one more person', $list."\r\nKU_new12345\r\n", People::with($list, 'KU_new12345', true));
$is('one less person', "# friends\r\n\r\nOU_76561190000000001\r\nnot an id", People::with($list, 'KU_abcd1234', false));
foreach (['KU_abcd1234' => 1, 'KU_a' => 0, "KU_abcd1234\n" => 0, 'KU_abc"); x(' => 0, 'OU_123456' => 1, 'ou_123456' => 0, 'Steam_1' => 0] as $id => $want) {
    $is('id '.json_encode($id), $want, preg_match(People::ID, (string) $id));
}
$is('tokens', [1, 0, 0, 0], [preg_match(Checks::TOKEN, 'pds-g^KU_abc123^AbCdEf0123456789+/='), preg_match(Checks::TOKEN, 'short'), preg_match(Checks::TOKEN, "abcdefghijklmnopqrstuvwx\ny"), preg_match(Checks::TOKEN, 'a b c d e f g h i j k l m n o p')]);

// Options of a world
$is('every option once and complete', [true, []], [count(Options::all()) > 150, array_keys(array_filter(Options::all(), fn (array $one): bool => ! isset(Options::KINDS[$one['kind']]) || ! in_array($one['usual'], Options::KINDS[$one['kind']], true)))]);

// Mods and Steam
$is('typed', ['378160973', '378160973', '378160973', '378160973', null, null, null, null], array_map(Workshop::id(...), ['378160973', ' https://steamcommunity.com/sharedfiles/filedetails/?id=378160973 ', 'https://steamcommunity.com/workshop/filedetails/?l=german&id=378160973&searchtext=x', 'workshop-378160973', 'https://evil.test/?id=1', 'https://steamcommunity.com.evil.test/sharedfiles/filedetails/?id=1', '0', '-5']));
$one = ['result' => 1, 'title' => "Bags\n\u{202e}x", 'consumer_app_id' => 322330, 'tags' => [['tag' => 'all_clients_require_mod'], ['tag' => 'version:1']], 'time_updated' => 5];
$is('a mod', ['name' => 'Bags x', 'fits' => true, 'side' => 'both', 'updated' => 5], Workshop::read($one));
$is('other mods', ['server', 'player', false, null], [Workshop::read(['tags' => []] + $one)['side'], Workshop::read(['tags' => [['tag' => 'client_only_mod']]] + $one)['side'], Workshop::read(['consumer_app_id' => 4000] + $one)['fits'], Workshop::read(['result' => 9])]);
$is('names of mods', [true, true, false, false, false], array_map(Mods::named(...), ['workshop-1', 'My mod (2)', '../x', "a\nb", '.x']));
$is('archives', [true, false, false, false], array_map(Worlds::archive(...), ['a b.ZIP', 'a.tar', '../a.zip', '.zip']));

// Planned times, also when the clocks change
$at = fn (string $time, string $zone): int => (new DateTimeImmutable($time, new DateTimeZone($zone)))->getTimestamp();
$is('today', $at('2026-12-28 05:00', 'Europe/Berlin'), Plan::next(['05:00', '17:00'], [1, 2, 3, 4, 5, 6, 7], 'Europe/Berlin', $at('2026-12-28 04:00', 'Europe/Berlin')));
$is('later today', $at('2026-12-28 17:00', 'Europe/Berlin'), Plan::next(['17:00', '05:00'], [1, 2, 3, 4, 5, 6, 7], 'Europe/Berlin', $at('2026-12-28 05:00', 'Europe/Berlin')));
$is('next Monday', $at('2027-01-04 05:00', 'Asia/Damascus'), Plan::next(['05:00'], [1], 'Asia/Damascus', $at('2026-12-28 05:00', 'Asia/Damascus')));
$is('summer time', $at('2027-03-28 05:00', 'Europe/Berlin'), Plan::next(['05:00'], [7], 'Europe/Berlin', $at('2027-03-27 12:00', 'Europe/Berlin')));
$is('no day', null, Plan::next(['05:00'], [], 'UTC', 0));
$is('own words', 'Off in 5!', Say::restart('Off in {minutes}!', 5, null));
$is('one line', 'a b', Say::clean("a\n\u{202e}b"));

// Only public addresses are asked
foreach (['https://127.0.0.1/', 'https://10.0.0.1/', 'https://169.254.169.254/', 'https://[::1]/', 'https://localhost/', 'http://api.steampowered.com/'] as $url) {
    $refused = false;
    try {
        Outside::to($url);
    } catch (Throwable) {
        $refused = true;
    }
    $is("inside address $url", true, $refused);
}
foreach (['::1' => 0, '::ffff:10.0.0.1' => 0, '64:ff9b::7f00:1' => 0, '2002:7f00:1::' => 0, 'fe80::1' => 0, 'fc00::1' => 0, '0.0.0.0' => 0, '100.64.0.1' => 0, '140.82.121.4' => 1, '2606:50c0:8000::153' => 1] as $address => $want) {
    $is("public $address", $want, (int) Outside::isPublic($address));
}

// The queue of a panel may take 128 MB, and with many extensions it holds 80 before it begins.
exec(PHP_BINARY.' -d memory_limit=128M '.__DIR__.'/memory.php '.escapeshellarg(dirname((string) (new ReflectionClass(\DontStarve\Entries::class))->getFileName())).' 2>&1', $memory, $ended);
$is('a large zip in a queue that is nearly full: '.implode(' ', $memory), 0, $ended);

echo $wrong ? "$asked asked, $wrong wrong\n" : "$asked asked, 0 wrong\n";
exit($wrong ? 1 : 0);
