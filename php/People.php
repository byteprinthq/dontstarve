<?php

declare(strict_types=1);

namespace DontStarve;

/**
 * The three lists the game reads when it starts: one Klei id in each line. Lines this does not know, notes for example, stay as they are.
 * An id is "KU_" with letters and digits, or "OU_" with digits for a server that is played offline.
 */
final class People
{
    public const array FILES = ['admin' => 'adminlist.txt', 'white' => 'whitelist.txt', 'block' => 'blocklist.txt'];

    public const string ID = '/^(?:KU_[A-Za-z0-9_-]{4,40}|OU_\d{4,30})$/D';

    /** @return list<string> */
    public static function ids(string $text): array
    {
        $all = array_map(trim(...), preg_split('/\r\n|\r|\n/', (string) preg_replace('/^\xEF\xBB\xBF/', '', $text)) ?: []);

        return array_values(array_unique(array_filter($all, fn (string $line): bool => preg_match(self::ID, $line) === 1)));
    }

    public static function with(string $text, string $id, bool $there): string
    {
        $break = str_contains($text, "\r\n") ? "\r\n" : "\n";
        if ($there) {
            return in_array($id, self::ids($text), true) ? $text : ($text === '' || str_ends_with($text, "\n") ? $text : $text.$break).$id.$break;
        }

        return implode('', array_filter(preg_split('/(?<=\n)/', $text) ?: [], fn (string $line): bool => trim($line, " \t\r\n\xEF\xBB\xBF") !== $id));
    }

    public static function path(Place $place, string $list): string
    {
        return $place->home().'/'.(self::FILES[$list] ?? throw new Refused('gone', 404));
    }

    /** @return list<string> */
    public static function all(Place $place, string $list): array
    {
        return self::ids(Keep::read($place->files, self::path($place, $list)) ?? '');
    }

    public static function put(Place $place, string $list, string $id, bool $there): void
    {
        $path = self::path($place, $list);
        Keep::change($place->files, 'people', [$path => self::with(Keep::read($place->files, $path) ?? '', $id, $there)]);
    }
}
