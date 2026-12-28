<?php

declare(strict_types=1);

namespace DontStarve;

use Throwable;

/**
 * Writes files so that they are never half, and keeps what was there before. Files that belong together are changed together, and every change can be
 * taken back: the state before it lies in its own folder, with a note of which file it was.
 */
final class Keep
{
    private const int MOST = 30;

    private const string HOME = ServerFiles::OURS.'/before';

    public const string STAMP = '/^\d{4}-\d\d-\d\d_\d\d-\d\d-\d\d-[0-9a-f]{4}$/D';

    /** One kind of change for each right. */
    public const array AREAS = ['settings', 'token', 'world', 'people', 'mods'];

    /** The time, to the 65536th of a second: two changes in the same second keep their order. */
    public static function stamp(): string
    {
        $now = microtime(true);

        return gmdate('Y-m-d_H-i-s', (int) $now).'-'.sprintf('%04x', (int) (($now - floor($now)) * 65536));
    }

    public static function when(string $stamp): string
    {
        return substr($stamp, 0, 10).'T'.str_replace('-', ':', substr($stamp, 11, 8)).'Z';
    }

    /**
     * A file, or null when it is not there. Between "the old one is put aside" and "the new one takes its place" the node may have gone away; then the
     * new one, which was read back whole before, still lies beside it and takes its place now.
     */
    public static function read(ServerFiles $files, string $path, int $most = 1_000_000): ?string
    {
        if ($files->size($path) === null && $files->size("$path.new") !== null) {
            rescue(fn () => $files->move([['from' => "$path.new", 'to' => $path]]), report: false);
        }

        return $files->text($path, $most);
    }

    /**
     * Every new text goes beside its file and is read back. Only when all of them are whole do they take their places.
     *
     * @param  array<string, string|null>  $texts  path => text, null: the file is to be gone
     * @return string|null the name of the state before; null: nothing was different
     */
    public static function change(ServerFiles $files, string $area, array $texts): ?string
    {
        foreach ($texts as $path => $text) {
            if (self::read($files, (string) $path) === $text) {
                unset($texts[$path]);
            }
        }
        if ($texts === []) {
            return null;
        }
        $stamp = self::stamp();
        $home = self::HOME."/$area/$stamp";
        $note = $aside = $in = $new = [];
        foreach (array_keys($texts) as $n => $path) {
            $there = $files->size((string) $path) !== null;
            $note[] = ['path' => $path, 'there' => $there];
            $there && $aside[] = ['from' => $path, 'to' => "$home/$n.txt"];
        }
        try {
            foreach ($texts as $path => $text) {
                if ($text === null) {
                    continue;
                }
                ServerFiles::above($path) === '' || $files->folder(ServerFiles::above($path));
                foreach (["$path.part", "$path.new"] as $old) {
                    $files->has($old) && $files->remove($old);
                }
                $new[] = "$path.part";
                self::whole($files, "$path.part", $text);
            }
            $files->folder($home);
            self::whole($files, "$home/note.json", (string) json_encode($note, JSON_UNESCAPED_SLASHES));
            // From here on ".new" says: this one is whole.
            foreach ($texts as $path => $text) {
                $text === null || $in[] = ['from' => "$path.new", 'to' => $path];
            }
            $in === [] || $files->move(array_map(fn (array $one): array => ['from' => "{$one['to']}.part", 'to' => $one['from']], $in));
            $new = array_column($in, 'from');
        } catch (Throwable $problem) {
            rescue(fn () => $files->remove($home, ...array_filter($new, $files->has(...))), report: false);
            throw ServerFiles::full($problem) ? new Refused('full') : $problem;
        }
        try {
            $aside === [] || $files->move($aside);
            $in === [] || $files->move($in);
            foreach ($texts as $path => $text) {
                throw_unless(($files->size($path) !== null) === ($text !== null), new Refused('not_whole'));
            }
        } catch (Throwable $problem) {
            rescue(function () use ($files, $aside, $in, $home): void {
                $files->fresh();
                foreach ($in as $one) {
                    // One that has arrived already makes room for the one of before.
                    $files->size($one['from']) === null && $files->size($one['to']) !== null && $files->move([['from' => $one['to'], 'to' => $one['from']]]);
                }
                foreach ($aside as $one) {
                    $files->size($one['from']) === null && $files->size($one['to']) !== null && $files->move([['from' => $one['to'], 'to' => $one['from']]]);
                }
                $left = array_filter(array_column($in, 'from'), $files->has(...));
                $files->remove($home, ...$left);
            }, report: false);
            throw $problem;
        }
        rescue(fn () => self::tidy($files, $area), report: false);

        return $stamp;
    }

    private static function whole(ServerFiles $files, string $path, string $text): void
    {
        $files->write($path, $text);
        throw_unless($files->text($path, 5_000_000) === $text, new Refused('not_whole'));
    }

    private static function tidy(ServerFiles $files, string $area): void
    {
        $old = array_slice(self::all($files, $area), self::MOST);
        $old === [] || $files->remove(...array_map(fn (array $one): string => self::HOME."/$area/{$one['id']}", $old));
    }

    /** @return list<array{id: string, at: string}> the states before each change, the newest first */
    public static function all(ServerFiles $files, string $area): array
    {
        $all = [];
        foreach ($files->in(self::HOME."/$area") as $id => $entry) {
            if ($entry['folder'] && preg_match(self::STAMP, (string) $id) === 1) {
                $all[] = ['id' => (string) $id, 'at' => self::when((string) $id)];
            }
        }
        rsort($all);

        return $all;
    }

    /** What the files of an earlier state held. @return array<string, string|null> path => text, null: it was not there */
    public static function state(Place $place, string $area, string $id): array
    {
        throw_unless(in_array($area, self::AREAS, true) && preg_match(self::STAMP, $id) === 1, new Refused('gone', 404));
        $home = self::HOME."/$area/$id";
        $note = json_decode((string) $place->files->text("$home/note.json"), true);
        throw_unless(is_array($note) && $note !== [], new Refused('gone', 404));
        $all = [];
        foreach ($note as $n => $one) {
            // The note lies on the server, where people can write: it brings back only files this page writes itself.
            throw_unless(is_array($one) && is_string($one['path'] ?? null) && self::ours($place, $area, $one['path']), new Refused('gone', 404));
            $all[$one['path']] = ($one['there'] ?? false) ? $place->files->text("$home/$n.txt") ?? throw new Refused('gone', 404) : null;
        }

        return $all;
    }

    private static function ours(Place $place, string $area, string $path): bool
    {
        $home = $place->home();
        $mine = match ($area) {
            'settings' => ["$home/cluster.ini"],
            'token' => ["$home/cluster_token.txt"],
            'people' => array_map(fn (string $file): string => "$home/$file", array_values(People::FILES)),
            'mods' => [$place->mods().'/dedicated_server_mods_setup.lua'],
            default => [],
        };
        $each = ['settings' => ['server.ini'], 'world' => ['worldgenoverride.lua', 'leveldataoverride.lua'], 'mods' => ['modoverrides.lua']][$area] ?? [];
        $folder = ServerFiles::above($path);

        return in_array($path, $mine, true) || (in_array(basename($path), $each, true) && ServerFiles::above($folder) === $home && Place::named(basename($folder)));
    }

    /**
     * What would be different, line by line for people. Passwords and the token are only named.
     *
     * @return list<array{file: string, name: string, from: string|null, to: string|null}>
     */
    public static function compare(Place $place, string $area, string $id): array
    {
        $all = [];
        foreach (self::state($place, $area, $id) as $path => $then) {
            $now = self::read($place->files, $path);
            if ($now === $then) {
                continue;
            }
            $file = substr($path, strlen($place->home()) + 1);
            $file = str_starts_with($path, $place->home().'/') ? $file : basename($path);
            [$old, $new] = [self::said($path, $now ?? ''), self::said($path, $then ?? '')];
            $many = [];
            foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $name) {
                $name = (string) $name;
                if (($old[$name] ?? null) !== ($new[$name] ?? null)) {
                    $hidden = Facts::secret($name) || $area === 'token';
                    $many[] = ['file' => $file, 'name' => $hidden && $area === 'token' ? '' : $name, 'from' => $hidden ? null : $old[$name] ?? '', 'to' => $hidden ? null : $new[$name] ?? ''];
                }
            }
            // Only spaces or comments, or a file nobody can read: named as a whole.
            $all = [...$all, ...($many === [] ? [['file' => $file, 'name' => '', 'from' => null, 'to' => null]] : $many)];
        }

        return array_slice($all, 0, 300);
    }

    /** @return array<string, string> */
    private static function said(string $path, string $text): array
    {
        return match (true) {
            str_ends_with($path, '.ini') => Ini::read($text)->values ?? [],
            basename($path) === 'dedicated_server_mods_setup.lua' => array_fill_keys(array_map(fn (string $id): string => "workshop-$id", Lua::calls($text)['mods']), 'on'),
            str_ends_with($path, '.lua') => Lua::values($text) ?? [],
            str_ends_with($path, 'cluster_token.txt') => ['token' => md5($text)],
            default => array_fill_keys(People::ids($text), 'on'),
        };
    }
}
