<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Support\Facades\Cache;

/** How the server is, said in sentences: a word for each, "checks.<word>" in every language. */
final class Checks
{
    public const string TOKEN = '~^[A-Za-z0-9+/=^_-]{20,500}$~D';

    /**
     * What the console told since the start. It shows only its last lines, so what was seen once is remembered as long as the same start lasts.
     *
     * @param  list<string>  $lines
     * @return array{found: array<string, string>, worlds: array<string, bool>}
     */
    public static function told(int $server, string $state, int $up, array $lines): array
    {
        $key = "dontstarve:told:$server";
        $since = $state === 'running' ? time() - $up : 0;
        $known = Cache::get($key);
        $same = is_array($known) && $since > 0 && abs($known['since'] - $since) < 60;
        $told = ['found' => Game::troubles($lines) + ($same ? $known['found'] : []), 'worlds' => Game::connected($lines) + ($same ? $known['worlds'] : [])];
        $since > 0 && Cache::put($key, ['since' => $same ? $known['since'] : $since] + $told, 604_800);

        return $told;
    }

    /**
     * @param  array<string, mixed>|null  $look
     * @param  array{found: array<string, string>, worlds: array<string, bool>}  $told
     * @return list<array{word: string, level: string, about: array<string, string|int>, to: ?string}>
     */
    public static function find(Place $place, Sheet $sheet, string $state, int $up, ?array $look, array $told): array
    {
        $all = [];
        $say = function (string $word, string $level, array $about = [], ?string $to = null) use (&$all): void {
            $all[$word] ??= ['word' => $word, 'level' => $level, 'about' => $about, 'to' => $to];
        };
        if ($sheet->trouble !== null) {
            $say($sheet->trouble === 'broken' ? 'config_broken' : 'no_config', 'bad', [], $sheet->trouble === 'broken' ? 'settings' : null);
        }
        $offline = $sheet->on('/NETWORK.offline_cluster');
        foreach (['token_expired' => 'settings', 'token_refused' => 'settings', 'port_taken' => 'settings', 'mods_setup' => 'mods', 'mods_list' => 'mods', 'mod_failed' => 'mods', 'world_file' => 'world'] as $word => $to) {
            isset($told['found'][$word]) && $say($word, 'bad', ['name' => $told['found'][$word]], $to);
        }
        if (! $offline) {
            $token = trim($place->files->text($place->home().'/cluster_token.txt', 5000) ?? '');
            $token === '' ? $say('token_missing', 'bad', [], 'settings') : (preg_match(self::TOKEN, $token) !== 1 && $say('token_odd', 'bad', [], 'settings'));
        }
        if ($sheet->trouble !== null) {
            return array_values($all);
        }
        self::waiting($place, $state, $up) && $say('waiting', 'note');
        $here = $place->shards();
        $shards = $sheet->on('/SHARD.shard_enabled');
        if ($place->heard() === null) {
            $say('unheard', 'bad');
        } elseif (! $sheet->on('/MISC.console_enabled')) {
            $say('console_off', 'bad', [], 'settings');
        } elseif (! $sheet->leads()) {
            $say('not_main', 'note');
        }
        if ($place->mode === 'both') {
            $shards || $say('shards_off', 'bad', [], 'settings');
            $lost = array_keys(array_filter($told['worlds'], fn (bool $on): bool => ! $on));
            if ($shards && $state === 'running' && $sheet->leads()) {
                ($look['others'] ?? null) === 0 && $up > 180 ? $say('caves_away', 'bad', ['name' => implode(', ', array_slice($here, 1))]) : (($look['others'] ?? null) === null && $lost !== [] && $say('caves_away', 'bad', ['name' => implode(', ', $lost)]));
            }
        } elseif ($place->mode === 'one' && $shards) {
            (string) $sheet->raw('/SHARD.cluster_key') === '' && $say('no_key', 'bad', [], 'settings');
            ! $sheet->leads() && in_array($sheet->raw('/SHARD.master_ip'), [null, '', '127.0.0.1'], true) && $say('main_here', 'bad', [], 'settings');
            $sheet->leads() && $state === 'running' && $up > 180 && ($look['others'] ?? null) === 0 && $say('caves_none', 'note');
        }
        $ports = $place->server->allocations->pluck('port')->map(fn (mixed $port): int => (int) $port)->all();
        $used = [];
        foreach ($here as $shard) {
            foreach (['NETWORK.server_port', 'STEAM.master_server_port', 'STEAM.authentication_port'] as $key) {
                $port = $sheet->raw("$shard/$key") === null ? null : $sheet->number("$shard/$key");
                if ($port !== null) {
                    isset($used[$port]) && $say('ports_same', 'bad', ['port' => $port], 'settings');
                    $used[$port] = true;
                }
            }
            $port = $sheet->number("$shard/NETWORK.server_port");
            if ($port !== null && ! in_array($port, $ports, true)) {
                $shard === $sheet->master() ? $say('port_closed', 'bad', ['port' => $port], 'settings') : $say('caves_port', 'note', ['port' => $port, 'name' => $shard], 'settings');
            }
        }
        foreach (['offline_mode' => 'NETWORK.offline_cluster', 'lan_only' => 'NETWORK.lan_only_cluster', 'group_only' => 'STEAM.steam_group_only'] as $word => $key) {
            $sheet->on("/$key") && $say($word, 'note', [], 'settings');
        }
        try {
            foreach (new Mods($place)->trouble as $file) {
                $say('lua_mods', 'bad', ['name' => $file], 'mods');
            }
            foreach ($here as $shard) {
                $world = in_array($shard, $place->folders(), true) ? new World($place, $shard, true) : null;
                $world?->trouble !== null && $say('lua_world', 'bad', ['name' => "$shard/$world->trouble"], 'world');
            }
        } catch (Refused) {
            $say('unreadable', 'bad');
        }

        return array_values($all);
    }

    /** Whether a file the game reads at its start is newer than the start: then it still plays with the one of before. */
    private static function waiting(Place $place, string $state, int $up): bool
    {
        if ($state !== 'running' || $up <= 0) {
            return false;
        }
        $home = $place->home();
        $files = [];
        foreach (['cluster.ini', 'cluster_token.txt', 'adminlist.txt', 'whitelist.txt'] as $file) {
            $files["$home/$file"] = 5;
        }
        $files[$place->mods().'/dedicated_server_mods_setup.lua'] = 5;
        foreach ($place->folders() as $shard) {
            foreach ([...World::FILES, 'modoverrides.lua'] as $file) {
                $files["$home/$shard/$file"] = 5;
            }
            // The game writes a number of its own into this one while it comes up.
            $files["$home/$shard/server.ini"] = 180;
        }

        return array_any($files, function (int $slack, string $path) use ($place, $up): bool {
            $changed = $place->files->in(ServerFiles::above($path))[basename($path)]['changed'] ?? '';

            return $changed !== '' && strtotime($changed) > time() - $up + $slack;
        });
    }
}
