<?php

declare(strict_types=1);

namespace DontStarve;

use Pterodactyl\Models\Server;

/**
 * The saved world: a folder "save" in the folder of each world, all of them together one game. Nothing is written over or deleted at once: what goes
 * away becomes a copy that can come back.
 */
final readonly class Worlds
{
    public const string COPIES = ServerFiles::OURS.'/worlds';

    public const string ARRIVALS = ServerFiles::OURS.'/arrivals';

    public const string UNPACKED = ServerFiles::OURS.'/unpacked';

    public const string PACKED = 'world.tar.gz';

    private const int MOST_FILES = 20_000;

    private const array WHYS = ['hand', 'plan', 'back', 'fresh', 'rollback', 'sent'];

    public function __construct(private Place $place) {}

    /** The most an archive may unpack to: no more than the disk of the server takes. */
    public static function room(Server $server): int
    {
        return min(20_000_000_000, $server->disk > 0 ? $server->disk * 1_048_576 : 20_000_000_000);
    }

    /** The worlds that have been saved, by name. @return list<string> */
    public function saved(): array
    {
        return array_values(array_filter($this->place->folders(), fn (string $shard): bool => $this->place->files->in($this->place->home()."/$shard/save") !== []));
    }

    /** Everything in the saved worlds, "Master/save/shardindex" => size. @return array<string, int> */
    public function tree(): array
    {
        $all = [];
        foreach ($this->saved() as $shard) {
            foreach ($this->place->files->tree($this->place->home()."/$shard/save", [], 8) as $name => $size) {
                $all["$shard/save/$name"] = $size;
            }
        }
        throw_if(count($all) > self::MOST_FILES, new Refused('too_many'));

        return $all;
    }

    /**
     * How each world lies here: its size, when it was saved last, and how many times back there are.
     *
     * @return list<array{shard: string, size: int, changed: string, points: list<string>}>
     */
    public function all(): array
    {
        $all = [];
        foreach ($this->saved() as $shard) {
            $home = $this->place->home()."/$shard/save";
            $points = $this->points($home);
            $all[] = ['shard' => $shard, 'size' => array_sum($this->place->files->tree($home, [], 8)), 'changed' => $points[0] ?? max('', ...array_column($this->place->files->in($home), 'changed')), 'points' => $points];
        }

        return $all;
    }

    /** The game keeps each save as a file with a number, in the folder of the session. The newest first. @return list<string> */
    private function points(string $home): array
    {
        $sessions = array_filter($this->place->files->in("$home/session"), fn (array $one): bool => $one['folder']);
        usort($sessions, fn (array $one, array $other): int => $other['changed'] <=> $one['changed']);
        if ($sessions === []) {
            return [];
        }
        $points = array_filter($this->place->files->in("$home/session/{$sessions[0]['name']}"), fn (array $one): bool => ! $one['folder'] && preg_match('/^\d{4,16}$/D', $one['name']) === 1);
        usort($points, fn (array $one, array $other): int => strcmp($other['name'], $one['name']));

        return array_slice(array_column($points, 'changed'), 0, 50);
    }

    /** @return list<array<string, mixed>> */
    public function copies(): array
    {
        $all = [];
        foreach ($this->place->files->in(self::COPIES) as $stamp => $entry) {
            $note = $entry['folder'] ? $this->note((string) $stamp) : null;
            $note === null || $all[] = ['id' => (string) $stamp, 'at' => $note['at'], 'why' => $note['why'], 'by' => $note['by'], 'size' => array_sum($note['files']), 'packed' => $note['packed'], 'of' => $note['of']];
        }
        usort($all, fn (array $one, array $other): int => strcmp($other['id'], $one['id']));

        return $all;
    }

    /** What a copy says about itself. It lies on the server, where people can write, so nothing in it is believed that could not be. @return array{at: string, why: string, by: string|null, packed: bool, of: list<string>, files: array<string, int>}|null */
    public function note(string $stamp): ?array
    {
        if (preg_match(Keep::STAMP, $stamp) !== 1) {
            return null;
        }
        $note = json_decode((string) $this->place->files->text(self::COPIES."/$stamp/note.json", 4_000_000), true);
        if (! is_array($note) || ! is_array($note['of'] ?? null) || ! is_array($note['files'] ?? null) || $note['of'] === [] || ! array_all($note['of'], fn (mixed $one): bool => is_string($one) && Place::named($one))) {
            return null;
        }
        $files = array_filter($note['files'], fn (mixed $size, string|int $name): bool => is_int($size) && $size >= 0 && ! str_contains("/$name/", '/../'), ARRAY_FILTER_USE_BOTH);

        return ['at' => Keep::when($stamp), 'why' => in_array($note['why'] ?? '', self::WHYS, true) ? $note['why'] : 'hand', 'by' => is_string($note['by'] ?? null) ? mb_substr($note['by'], 0, 100) : null, 'packed' => (bool) ($note['packed'] ?? false), 'of' => array_values(array_unique($note['of'])), 'files' => $files];
    }

    /** @param list<string> $of @param array<string, int> $files */
    public function sign(string $stamp, array $of, string $why, ?string $by, bool $packed, array $files): void
    {
        $this->place->files->folder(self::COPIES."/$stamp");
        $this->place->files->write(self::COPIES."/$stamp/note.json", (string) json_encode(['of' => $of, 'why' => $why, 'by' => $by, 'packed' => $packed, 'files' => (object) $files], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** Of the copies made by themselves only the newest stay. Those a person made or sent are never cleared away. */
    public function tidy(int $most): void
    {
        $old = array_slice(array_values(array_filter($this->copies(), fn (array $copy): bool => $copy['why'] === 'plan')), max(1, $most));
        $old === [] || $this->place->files->remove(...array_map(fn (array $copy): string => self::COPIES."/{$copy['id']}", $old));
    }

    public static function archive(string $name): bool
    {
        return preg_match('/^[^\/\\\\\x00-\x1f]{1,200}\.zip$/Diu', $name) === 1 && ! str_contains($name, '..') && $name[0] !== '.';
    }

    /** Archives that were uploaded or put there by SFTP. @return list<array{name: string, size: int, changed: string}> */
    public function arrivals(): array
    {
        $all = array_filter($this->place->files->in(self::ARRIVALS), fn (array $entry): bool => ! $entry['folder'] && self::archive($entry['name']));

        return array_values(array_map(fn (array $entry): array => array_diff_key($entry, ['folder' => 0]), $all));
    }

    /**
     * The saved worlds in an unpacked archive: folders "save" with the game's own index in them. The folder above says which world it is; one that says
     * nothing is taken for the main world.
     *
     * @return array<string, string> world => folder
     */
    public function find(string $folder, string $main, int $deep = 5, string $above = ''): array
    {
        $all = [];
        foreach ($this->place->files->in($folder) as $name => $entry) {
            if (! $entry['folder']) {
                continue;
            }
            $name = (string) $name;
            $in = $this->place->files->in("$folder/$name");
            if ($name === 'save' && (isset($in['shardindex']) || isset($in['saveindex']) || ($in['session']['folder'] ?? false))) {
                $shard = array_find($this->place->folders(), fn (string $one): bool => strcasecmp($one, $above) === 0) ?? (Place::named($above) ? $above : $main);
                throw_if(isset($all[$shard]), new Refused('archive'));
                $all[$shard] = "$folder/$name";
            } elseif ($deep > 0) {
                foreach ($this->find("$folder/$name", $main, $deep - 1, $name) as $shard => $path) {
                    throw_if(isset($all[$shard]), new Refused('archive'));
                    $all[$shard] = $path;
                }
            }
        }

        return $all;
    }
}
