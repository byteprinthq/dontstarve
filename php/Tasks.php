<?php

declare(strict_types=1);

namespace DontStarve;

use Closure;
use Illuminate\Support\Facades\Crypt;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/**
 * What a job does, mostly while the server is off. Each task may be cut off at any place and is called again with what it noted in "s".
 * It gives back the seconds to wait before it is called again, or null when it is finished.
 */
final readonly class Tasks
{
    private const int LONGEST = 3600;

    /** Tasks that only write small files; they need no queue. */
    public const array SMALL = ['settings', 'world', 'people', 'mods', 'past'];

    private ServerFiles $files;

    /** @param Closure(array<string, mixed>): mixed $note keeps the state */
    public function __construct(private Place $place, private ?User $user, private ?Job $job, private Closure $note)
    {
        $this->files = $place->files;
    }

    /** One small change without a job, while the game runs and reads the file only at its next start. @param array<string, mixed> $do */
    public static function now(Place $place, User $user, array $do): void
    {
        throw_unless(in_array($do['type'], self::SMALL, true), new Refused('value', 422));
        new self($place, $user, null, fn (): null => null)->{$do['type']}($do);
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return $this->job->data['s'] ?? [];
    }

    /** @param array{sealed: string} $do */
    public function settings(array $do): ?int
    {
        [$values, $was] = json_decode(Crypt::decryptString($do['sealed']), true, 8, JSON_THROW_ON_ERROR);
        $sheet = new Sheet($this->place);
        foreach ($was as $id => $before) {
            $now = $sheet->raw((string) $id);
            // Somebody else changed the same setting while the players were warned: theirs is not written over unseen.
            throw_unless($now === $before || $now === ($values[$id] ?? null), new Refused('changed'));
        }
        $sheet->write($values, $this->user);

        return null;
    }

    /** @param array{shard: string, main: bool, values: array<string, string>, was: array<string, string>} $do */
    public function world(array $do): ?int
    {
        $world = new World($this->place, $do['shard'], $do['main']);
        foreach ($world->was($do['values']) as $id => $now) {
            throw_unless($now === ($do['was'][$id] ?? '') || $now === $do['values'][$id], new Refused('changed'));
        }
        $world->write($do['values']);

        return null;
    }

    /** @param array{list: string, id: string, there: bool} $do */
    public function people(array $do): ?int
    {
        People::put($this->place, $do['list'], $do['id'], $do['there']);

        return null;
    }

    /** @param array{want: array<string, mixed>, mark: string} $do */
    public function mods(array $do): ?int
    {
        $mods = new Mods($this->place);
        if ($mods->mark !== $do['mark']) {
            // Either it was written already and the job was cut off behind it, or somebody else was faster.
            throw_unless($this->state()['begun'] ?? false, new Refused('changed'));

            return null;
        }
        ($this->note)(['begun' => true]);
        $mods->write($do['want']);

        return null;
    }

    /** Files as they were before one of the last changes. @param array{area: string, id: string, was: array<string, string|null>} $do */
    public function past(array $do): ?int
    {
        $then = Keep::state($this->place, $do['area'], $do['id']);
        foreach ($then as $path => $text) {
            $now = Keep::read($this->files, $path);
            throw_unless($now === $text || self::print($now) === ($do['was'][$path] ?? null), new Refused('changed'));
        }
        Keep::change($this->files, $do['area'], $then);

        return null;
    }

    public static function print(?string $text): ?string
    {
        return $text === null ? null : md5($text);
    }

    /** Packs the saved worlds into one archive in our folder. @param array{why: string} $do */
    public function copy(array $do): ?int
    {
        $s = $this->state();
        $worlds = new Worlds($this->place);
        $home = $this->place->home();
        $of = $s['of'] ?? $worlds->saved();
        if ($of === []) {
            // Before a planned restart there may simply be no world yet.
            throw_if($do['why'] === 'hand', new Refused('no_world'));

            return null;
        }
        $list = fn (): array => array_values(array_filter(array_map(strval(...), array_keys($this->files->in($home))), fn (string $name): bool => str_ends_with($name, '.tar.gz')));
        if (! isset($s['packing'])) {
            $this->files->fresh();
            $s = ['of' => $of, 'before' => $list(), 'mark' => $this->mark($of), 'packing' => time()] + $s;
            ($this->note)($s);
            try {
                $this->files->pack($home, array_map(fn (string $shard): string => "$shard/save", $of));
            } catch (DaemonConnectionException $problem) {
                // Nothing is being packed: asked again, not waited for an hour with the server off.
                ($this->note)(array_diff_key($s, ['packing' => 0]));
                throw $problem;
            }
        }
        $this->files->fresh();
        $made = array_values(array_diff($list(), $s['before']));
        if ($made === [] || ($size = (int) $this->files->size("$home/$made[0]")) === 0 || $size !== ($s['seen'] ?? null)) {
            throw_if(time() - $s['packing'] > self::LONGEST, new Refused('copy_failed'));
            ($this->note)(['seen' => $size ?? 0] + $s);

            return 3;
        }
        if ($s['mark'] !== $this->mark($of)) {
            // The game saved in between: such a copy may hold two different moments.
            $this->files->remove("$home/$made[0]");
            throw_if(($s['again'] ?? 0) >= 4, new Refused('restless'));
            ($this->note)(['of' => $of, 'again' => ($s['again'] ?? 0) + 1]);

            return 5;
        }
        $stamp = Keep::stamp();
        $this->files->folder(Worlds::COPIES."/$stamp");
        $this->files->move([['from' => "$home/$made[0]", 'to' => Worlds::COPIES."/$stamp/".Worlds::PACKED]]);
        $worlds->sign($stamp, $of, $do['why'], $this->user?->username, true, $worlds->tree());
        $worlds->tidy((int) (new ExtensionSettings('dontstarve')->get('copies') ?? 10));

        return null;
    }

    /** Changes when the game saves. @param list<string> $of */
    private function mark(array $of): string
    {
        $this->files->fresh();
        $all = [];
        $walk = function (string $folder, int $deep) use (&$walk, &$all): void {
            foreach ($this->files->in($folder) as $name => $entry) {
                $entry['folder'] ? $deep > 0 && $walk("$folder/$name", $deep - 1) : $all[] = "$folder/$name:{$entry['size']}:{$entry['changed']}";
            }
        };
        foreach ($of as $shard) {
            $walk($this->place->home()."/$shard/save", 8);
        }
        sort($all);

        return md5(implode("\n", $all));
    }

    /** What is saved now becomes a copy that can come back the same way. @param array<string, mixed> $s @return array<string, mixed> */
    private function aside(string $why, array $s): array
    {
        if ($s['moved'] ?? false) {
            return $s;
        }
        $worlds = new Worlds($this->place);
        if (! isset($s['aside'])) {
            $of = $worlds->saved();
            $stamp = Keep::stamp();
            $s = ['was' => $of, 'aside' => $of === [] ? '' : $stamp] + $s;
            // Signed first: also half of it can be found again.
            $of === [] || $worlds->sign($stamp, $of, $why, $this->user?->username, false, $worlds->tree());
            ($this->note)($s);
        }
        foreach ($s['aside'] === '' ? [] : $s['was'] as $shard) {
            $this->shift($this->place->home()."/$shard/save", Worlds::COPIES."/{$s['aside']}/files/$shard/save");
        }
        $s['moved'] = true;
        ($this->note)($s);

        return $s;
    }

    private function shift(string $from, string $to): void
    {
        $this->files->fresh();
        $moves = [];
        foreach (array_keys($this->files->in($from)) as $name) {
            $this->files->has("$to/$name") || $moves[] = ['from' => "$from/$name", 'to' => "$to/$name"];
        }
        if ($moves !== []) {
            $this->files->folder($to);
            $this->files->move($moves);
        }
    }

    /** A new world: the saved ones become a copy, and the game makes new ones when it starts. @param array<string, mixed> $do */
    public function fresh(array $do): ?int
    {
        $this->aside('fresh', $this->state());

        return null;
    }

    /** A way back went wrong. @param array<string, mixed> $s */
    public function undo(array $s): void
    {
        $home = $this->place->home();
        // Where it came from it still is, or it goes back there.
        if (isset($s['source']) && ($s['moved'] ?? false)) {
            foreach ($s['of'] as $shard) {
                $this->shift("$home/$shard/save", "{$s['source']}/$shard/save");
            }
        }
        // Only once everything of before is safe aside, what lies here is the half that was being brought.
        if (($s['moved'] ?? false) && isset($s['bringing'])) {
            $this->files->fresh();
            foreach ($s['of'] as $shard) {
                $half = array_map(strval(...), array_keys($this->files->in("$home/$shard/save")));
                $half === [] || $this->files->remove(...array_map(fn (string $name): string => "$home/$shard/save/$name", $half));
            }
        }
        if ($s['aside'] !== '') {
            foreach ($s['was'] as $shard) {
                $this->shift(Worlds::COPIES."/{$s['aside']}/files/$shard/save", "$home/$shard/save");
            }
            $this->files->remove(Worlds::COPIES."/{$s['aside']}");
        }
    }

    /** Brings a copy back. @param array{copy: string} $do */
    public function back(array $do): ?int
    {
        $worlds = new Worlds($this->place);
        $note = $worlds->note($do['copy']) ?? throw new Refused('gone');
        $s = $this->state();
        $home = $this->place->home();
        $from = Worlds::COPIES."/{$do['copy']}";
        if (! isset($s['aside'])) {
            throw_unless($this->files->has($note['packed'] ? "$from/".Worlds::PACKED : "$from/files"), new Refused('gone'));
            ($this->note)($s = ['of' => $note['of']] + $s);
        }
        $s = $this->aside('back', $s);
        if (! $note['packed']) {
            $s = ['source' => "$from/files"] + $s;
            ($this->note)($s);
            foreach ($note['of'] as $shard) {
                $this->shift("$from/files/$shard/save", "$home/$shard/save");
            }
        } elseif (! isset($s['bringing']) || ($s['again'] ?? false)) {
            $s = ['bringing' => time(), 'again' => false] + $s;
            ($this->note)($s);
            try {
                $done = $this->files->unpack("$from/".Worlds::PACKED, $home);
            } catch (DaemonConnectionException $problem) {
                // A node that fails once may only have stumbled: it is asked twice more before the copy is called broken.
                $refused = ServerFiles::refused($problem);
                throw_if($refused && ($s['tries'] ?? 0) >= 2, new Refused('copy_broken'));
                // The node was away or had too much to do: asked again, and the copy is not called broken.
                ($this->note)(['again' => true, 'tries' => ($s['tries'] ?? 0) + (int) $refused] + $s);
                throw_unless($refused, $problem);

                return 5;
            }
            ($this->note)($s = ['told' => $done] + $s);
        }
        $this->files->fresh();
        $there = [];
        foreach ($note['of'] as $shard) {
            foreach ($this->files->tree("$home/$shard/save", [], 8) as $name => $size) {
                $there["$shard/save/$name"] = $size;
            }
        }
        if (! array_all($note['files'], fn (int $size, string|int $name): bool => ($there[$name] ?? null) === $size)) {
            throw_if(! $note['packed'] || ($s['told'] ?? true) || time() - $s['bringing'] > self::LONGEST, new Refused('copy_broken'));

            return 4;
        }
        // The files are the world now: an empty copy is not kept.
        $note['packed'] || $this->files->remove($from);

        return null;
    }

    /** Back in time, by the game itself. @param array{count: int} $do */
    public function rollback(array $do): ?int
    {
        return $this->told(fn (Game $game): bool => $game->rollback($do['count']));
    }

    /** New maps in every world that is connected, by the game itself. @param array<string, mixed> $do */
    public function regenerate(array $do): ?int
    {
        return $this->told(fn (Game $game): bool => $game->regenerate());
    }

    private function told(Closure $say): ?int
    {
        // Noted before it is said: cut off in between it is not said a second time, or the world would go back twice.
        throw_if(isset($this->state()['said']), new Refused('unheard'));
        $console = new Console($this->place->server);
        throw_unless($console->state() === 'running', new Refused('offline'));
        ($this->note)(['said' => time()]);
        throw_unless($say(new Game($this->place->server, $console)), new Refused('unheard'));

        return null;
    }

    /** Unpacks an archive with saved worlds; they become a copy that can be put back like any other. @param array{file: string, main: string} $do */
    public function take(array $do): ?int
    {
        throw_unless(Worlds::archive($do['file']), new Refused('gone'));
        $worlds = new Worlds($this->place);
        $s = $this->state();
        $archive = Worlds::ARRIVALS."/{$do['file']}";
        $to = Worlds::UNPACKED."/{$this->job->id}";
        if (! isset($s['bringing'])) {
            throw_unless($this->files->has($archive), new Refused('gone'));
            Entries::check($this->files, $archive, Worlds::room($this->place->server));
            $this->files->folder($to);
            ($this->note)($s = ['bringing' => time()]);
            try {
                ($this->note)($s = ['told' => $this->files->unpack($archive, $to)] + $s);
            } catch (DaemonConnectionException $problem) {
                if (ServerFiles::refused($problem)) {
                    throw new Refused('archive');
                }
                // The node was away: asked again, not waited for.
                ($this->note)([]);
                throw $problem;
            }
        }
        $this->files->fresh();
        if (! isset($s['stamp'])) {
            $tree = md5(json_encode($this->files->tree($to, [], 12)) ?: '');
            // Without a word from the node it is finished when nothing grows any more.
            if (! ($s['told'] ?? false) && $tree !== ($s['seen'] ?? null)) {
                throw_if(time() - $s['bringing'] > self::LONGEST, new Refused('archive'));
                ($this->note)(['seen' => $tree] + $s);

                return 8;
            }
            $found = $worlds->find($to, $do['main']);
            throw_if($found === [], new Refused('no_save'));
            $files = [];
            foreach ($found as $shard => $folder) {
                foreach ($this->files->tree($folder, [], 8) as $name => $size) {
                    $files["$shard/save/$name"] = $size;
                }
            }
            ($this->note)($s = ['stamp' => Keep::stamp(), 'found' => $found, 'files' => $files] + $s);
        }
        $home = Worlds::COPIES."/{$s['stamp']}";
        $worlds->sign($s['stamp'], Place::sorted(array_map(strval(...), array_keys($s['found']))), 'sent', $this->user?->username, false, $s['files']);
        foreach ($s['found'] as $shard => $folder) {
            $this->files->folder("$home/files/$shard");
            $this->files->has("$home/files/$shard/save") || $this->files->move([['from' => $folder, 'to' => "$home/files/$shard/save"]]);
        }
        $this->files->has($archive) && $this->files->remove($archive);
        $this->clear();

        return null;
    }

    /** What was unpacked and is needed no more. */
    public function clear(): void
    {
        $folder = Worlds::UNPACKED."/{$this->job?->id}";
        $this->files->fresh();
        $this->job !== null && $this->files->has($folder) && $this->files->remove($folder);
    }
}
