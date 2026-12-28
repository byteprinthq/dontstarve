<?php

declare(strict_types=1);

namespace DontStarve;

/**
 * What is known about the settings: where they stand in the form, limits, choices, the usual value. A setting that is only in the file appears by
 * itself, under its own name. The names, limits and usual values: see "Where the facts come from" in the README.
 */
final class Facts
{
    /** cluster.ini, for all worlds of a server together. Each of these has words in every language. */
    public const array CLUSTER = [
        'server' => ['NETWORK.cluster_name', 'NETWORK.cluster_description', 'NETWORK.cluster_password', 'NETWORK.cluster_intention', 'NETWORK.cluster_language', 'GAMEPLAY.max_players', 'NETWORK.whitelist_slots'],
        'rules' => ['GAMEPLAY.game_mode', 'GAMEPLAY.pvp', 'GAMEPLAY.pause_when_empty', 'GAMEPLAY.vote_enabled', 'NETWORK.autosaver_enabled', 'MISC.max_snapshots'],
        'listing' => ['NETWORK.offline_cluster', 'NETWORK.lan_only_cluster', 'STEAM.steam_group_only', 'STEAM.steam_group_id', 'STEAM.steam_group_admins'],
        'technical' => ['NETWORK.tick_rate', 'NETWORK.connection_timeout', 'MISC.console_enabled', 'SHARD.shard_enabled', 'SHARD.bind_ip', 'SHARD.master_ip', 'SHARD.master_port', 'SHARD.cluster_key'],
    ];

    /** server.ini, for each world. */
    public const array SHARD = ['NETWORK.server_port', 'STEAM.master_server_port', 'STEAM.authentication_port', 'SHARD.is_master', 'SHARD.name', 'SHARD.id', 'ACCOUNT.encode_user_path'];

    /** The files of a world and the way between the worlds hang on these. Changed here, a world or its players would be lost. */
    public const array SHUT = ['SHARD.is_master', 'SHARD.name', 'SHARD.id', 'ACCOUNT.encode_user_path'];

    public const array SWITCHES = ['GAMEPLAY.pvp', 'GAMEPLAY.pause_when_empty', 'GAMEPLAY.vote_enabled', 'NETWORK.autosaver_enabled', 'NETWORK.offline_cluster', 'NETWORK.lan_only_cluster', 'STEAM.steam_group_only', 'STEAM.steam_group_admins', 'MISC.console_enabled', 'SHARD.shard_enabled', 'SHARD.is_master', 'ACCOUNT.encode_user_path'];

    /** Every choice has words. A value that is not here stays possible where the file has it already. */
    public const array CHOICES = ['GAMEPLAY.game_mode' => ['survival', 'endless', 'wilderness'], 'NETWORK.cluster_intention' => ['cooperative', 'social', 'competitive', 'madness']];

    /** Whole numbers: least, most. */
    public const array NUMBERS = [
        'GAMEPLAY.max_players' => [1, 64], 'NETWORK.whitelist_slots' => [0, 64], 'NETWORK.tick_rate' => [15, 60], 'NETWORK.connection_timeout' => [1000, 120_000], 'MISC.max_snapshots' => [1, 200],
        'SHARD.master_port' => [1024, 65535], 'NETWORK.server_port' => [1024, 65535], 'STEAM.master_server_port' => [1024, 65535], 'STEAM.authentication_port' => [1024, 65535], 'STEAM.steam_group_id' => [0, 999_999_999_999],
    ];

    public const array USUAL = ['GAMEPLAY.game_mode' => 'survival', 'GAMEPLAY.max_players' => '16', 'GAMEPLAY.pvp' => 'false', 'GAMEPLAY.pause_when_empty' => 'false', 'GAMEPLAY.vote_enabled' => 'true', 'NETWORK.autosaver_enabled' => 'true',
        'NETWORK.whitelist_slots' => '0', 'MISC.max_snapshots' => '6', 'MISC.console_enabled' => 'true', 'NETWORK.offline_cluster' => 'false', 'NETWORK.lan_only_cluster' => 'false', 'STEAM.steam_group_only' => 'false', 'STEAM.steam_group_admins' => 'false', 'STEAM.steam_group_id' => '0',
        'NETWORK.tick_rate' => '15', 'NETWORK.connection_timeout' => '8000', 'SHARD.shard_enabled' => 'false', 'SHARD.master_port' => '10888', 'NETWORK.server_port' => '10999'];

    /** The way this page writes a name, whatever letters the file has. */
    public static function named(string $id): string
    {
        static $all = null;
        if ($all === null) {
            $all = [];
            foreach ([...array_merge(...array_values(self::CLUSTER)), ...self::SHARD] as $one) {
                $all[strtolower($one)] = $one;
            }
        }

        return $all[strtolower($id)] ?? $id;
    }

    public static function group(string $id): string
    {
        return array_find_key(self::CLUSTER, fn (array $names): bool => in_array($id, $names, true)) ?? 'silent';
    }

    /** A setting that must never reach the browser, also one that comes with a later version. */
    public static function secret(string $id): bool
    {
        return preg_match('/password|secret|token|cluster_key/i', $id) === 1;
    }

    public static function kind(string $id, string $now): string
    {
        return match (true) {
            self::secret($id) => 'secret',
            isset(self::CHOICES[$id]) => 'choice',
            isset(self::NUMBERS[$id]) => 'whole',
            in_array($id, self::SWITCHES, true), preg_match('/^(true|false)$/i', $now) === 1 => 'switch',
            default => 'text',
        };
    }
}
