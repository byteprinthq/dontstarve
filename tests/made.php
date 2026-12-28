<?php

// What several tests need: the files of a server with comments and strangers in them, a modinfo.lua, and archives, also wicked ones.
declare(strict_types=1);

const HOME = 'DoNotStarveTogether/config/server';

function cluster(): string
{
    return "; made by the installer\r\n[GAMEPLAY]\r\ngame_mode = survival\r\nmax_players = 16\r\npvp = false\r\n\r\n[NETWORK]\r\ncluster_name = My world\r\nCluster_Description = = both = \r\ncluster_password = hidden-word\r\nnew_thing = as it is\r\nnew_secret = hidden-too\r\n\r\n"
        ."[MISC]\r\nconsole_enabled = true\r\n\r\n[SHARD]\r\nshard_enabled = true\r\nbind_ip = 127.0.0.1\r\nmaster_ip = 127.0.0.1\r\nmaster_port = 11001\r\ncluster_key = hidden-key\r\n";
}

function shard(bool $main, int $port): string
{
    return "[NETWORK]\nserver_port = $port\n\n[SHARD]\nis_master = ".($main ? 'true' : "false\nname = Caves\nid = 1234")."\n\n[ACCOUNT]\nencode_user_path = true\n";
}

const WORLDGEN = <<<'LUA'
-- a word of the owner
return {
    override_enabled = true, -- this one matters
    settings_preset = "SURVIVAL_TOGETHER",
    overrides = {
        day = "default",   -- night and day
        ['autumn'] = 'longseason',
        own_mod_thing = "yes",
        season_start = some_function(3, { 1 }),
    },
}
LUA;

const MODINFO = <<<'LUA'
name = "Bigger \"Bags\""
description = [[Many lines
with function and end in them]]
author = 'Somebody' version = "1.2.3"
api_version = 10
all_clients_require_mod = true
local sizes = { { description = "Small", data = 1 }, { description = "Large", data = 2.5 } }
local function other(n) if n then return { n } elseif true then for i = 1, 2 do print(i) end end end
configuration_options = {
    { name = "", label = "A title", options = { { description = "", data = 0 } }, default = 0 },
    { name = "size", label = "Size", hover = "How <b>large</b>", options = sizes, default = 1 },
    { name = "night", label = "At night", options = { { description = "On", data = true }, { description = "Off", data = false } }, default = false },
    { name = "key", label = "Key", options = other(3), default = "K" },
}
if folder_name then name = name .. " x" end
LUA;

/** @param array<string, string> $files */
function archive(array $files, ?callable $more = null): string
{
    $path = tempnam('/tmp', 'dstar');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $text) {
        $zip->addFromString($name, $text);
    }
    $more && $more($zip);
    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
}
