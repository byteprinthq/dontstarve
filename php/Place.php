<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/**
 * Whether a server runs Don't Starve Together, which worlds it runs, and where on it things lie. The game runs one program for each world: one for the
 * surface ("Master") and one for the caves. Some eggs start both in one server, others one in each server, and the start command says which.
 * Paths are seen from the root of the server, without a slash in front.
 */
final class Place
{
    public const string PROGRAM = 'dontstarve_dedicated_server_nullrenderer';

    /** The game's own names where the start command says nothing. */
    private const array USUAL = ['persistent_storage_root' => '~/.klei', 'conf_dir' => 'DoNotStarveTogether', 'cluster' => 'Cluster_1', 'shard' => 'Master'];

    /** Where a start script of its own mostly keeps them. */
    private const array GUESSES = ['.klei/DoNotStarveTogether/Cluster_1', 'DoNotStarveTogether/config/server', 'DoNotStarveTogether/Cluster_1', '.klei/DoNotStarveTogether/MyDediServer'];

    /** "both": one server runs several worlds; "one": only one of them; "script": the start command hides it, so it is read from the folders. */
    public readonly string $mode;

    private ?string $home = null;

    private function __construct(public readonly Server $server, public readonly ServerFiles $files, public readonly Bound $bound)
    {
        $this->mode = match (count($bound->commands)) {
            0 => 'script',
            1 => 'one',
            default => 'both',
        };
    }

    public static function fits(Server $server): bool
    {
        $chosen = array_filter(array_map(fn (mixed $name): string => mb_strtolower(trim((string) $name)), (array) (new ExtensionSettings('dontstarve')->get('eggs') ?? [])));
        if ($chosen !== []) {
            return in_array(mb_strtolower($server->egg->name), $chosen, true);
        }

        return str_contains((string) $server->startup, self::PROGRAM) || preg_match('/don.?t\s*starve/iu', $server->egg->name) === 1
            // The number of the program at Steam. The menu asks this for every server, so an egg is only looked at now and then.
            || Cache::remember('dontstarve:egg:'.$server->egg_id, 600, fn (): bool => $server->egg->variables()->where('default_value', '343050')->exists());
    }

    public static function of(Server $server, ?ServerFiles $files = null): self
    {
        throw_unless(self::fits($server), new Refused('game', 404));

        return new self($server, $files ?? new ServerFiles($server), Bound::of($server));
    }

    /**
     * Every start of the game in a start command, with its options.
     *
     * @return list<array{options: array<string, string>, behind: bool, in: string}> behind: runs in the background and does not hear the console
     */
    public static function commands(string $startup): array
    {
        $part = preg_split('/[^\s"\'();&|]*'.self::PROGRAM.'[^\s"\'();&|]*["\']?/', $startup) ?: [];
        $front = (string) array_shift($part);
        $all = [];
        $in = '';
        foreach ($part as $rest) {
            if (preg_match_all('/(?:^|[;&|(]\s*)cd\s+(?:"([^"]*)"|\'([^\']*)\'|([^\s;&|]+))/', $front, $went, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL) > 0) {
                $last = end($went);
                $in = $last[1] ?? $last[2] ?? $last[3] ?? '';
            }
            // Where the output goes is no option, and its "&" does not send anything to the background.
            $bare = (string) preg_replace('/\d?>>?\s*(?:&\s*)?(?:"[^"]*"|[^\s;&|)]+)|&>>?\s*[^\s;&|)]+/', ' ', $rest);
            preg_match('/^(?:"[^"]*"|\'[^\']*\'|[^"\';&|)])*/', $bare, $own);
            preg_match_all('/(?<=\s)-{1,2}([a-z_]+)(?:[\s=]+(?!-{1,2}[a-z_])("[^"]*"|\'[^\']*\'|[^\s"\']+))?/i', ' '.$own[0], $found, PREG_SET_ORDER);
            $options = [];
            foreach ($found as $one) {
                $options[strtolower($one[1])] = trim($one[2] ?? '', '"\'');
            }
            $all[] = ['options' => $options, 'behind' => preg_match('/\bcoproc\b[^;]*$/', $front) === 1 || preg_match('/^[^;&]*&(?!&)/', substr($bare, strlen($own[0]))) === 1, 'in' => $in];
            $front = $rest;
        }

        return $all;
    }

    /** A folder as the game names it, seen from the root of the server; "" is the root itself. Null: outside of the server. */
    public static function inside(string $path, string $from = ''): ?string
    {
        $path = trim(str_replace('\\', '/', $path));
        $path = (string) preg_replace(['~^(?:\~|\$HOME|\$\{HOME\})(?=/|$)~', '~^/mnt/server(?=/|$)~'], '/home/container', $path);
        if (preg_match('~^/home/container(?:/|$)~', $path) === 1) {
            $path = substr($path, 15);
        } elseif (str_starts_with($path, '/')) {
            return null;
        } elseif ($from !== '') {
            $path = "$from/$path";
        }
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '..') {
                if ($parts === []) {
                    return null;
                }
                array_pop($parts);
            } elseif ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }
        $path = implode('/', $parts);

        return preg_match('~[\x00-\x1f]|^[A-Za-z]:~', $path) === 1 || preg_match('~^'.preg_quote(ServerFiles::OURS, '~').'(?:/|$)~', $path) === 1 ? null : $path;
    }

    private function said(int $command, string $option): string
    {
        $said = $this->bound->fill($this->bound->commands[$command]['options'][$option] ?? '');

        return $said === '' ? self::USUAL[$option] ?? '' : $said;
    }

    private function from(int $command): string
    {
        return self::inside($this->bound->fill($this->bound->commands[$command]['in'])) ?? '';
    }

    /** The folder with cluster.ini and one folder for each world. */
    public function home(): string
    {
        if ($this->home !== null) {
            return $this->home;
        }
        if ($this->mode === 'script') {
            foreach (self::GUESSES as $one) {
                if ($this->files->has("$one/cluster.ini")) {
                    return $this->home = $one;
                }
            }

            return $this->home = self::GUESSES[0];
        }
        $root = self::inside($this->said(0, 'persistent_storage_root'), $this->from(0));
        $home = $root === null ? null : self::inside("$root/".$this->said(0, 'conf_dir').'/'.$this->said(0, 'cluster'));
        throw_if($home === null || $home === '', new Refused('outside'));

        return $this->home = $home;
    }

    public static function named(string $name): bool
    {
        return preg_match('/^[\w][\w .-]{0,59}$/D', $name) === 1 && ! str_contains($name, '..') && ! str_ends_with($name, '.');
    }

    /** The worlds this server runs, the one that hears the console first. @return list<string> */
    public function shards(): array
    {
        if ($this->mode === 'script') {
            return $this->folders();
        }
        $all = [];
        foreach ($this->bound->commands as $n => $command) {
            $name = $this->said($n, 'shard');
            if (self::named($name) && ! in_array($name, $all, true)) {
                $command['behind'] ? $all[] = $name : array_unshift($all, $name);
            }
        }
        throw_if($all === [], new Refused('outside'));

        return $all;
    }

    /** Every world that has a folder here, whether this server runs it or not. @return list<string> */
    public function folders(): array
    {
        $all = [];
        foreach ($this->files->in($this->home()) as $name => $entry) {
            $name = (string) $name;
            if ($entry['folder'] && self::named($name) && array_intersect(['server.ini', 'worldgenoverride.lua', 'leveldataoverride.lua', 'modoverrides.lua', 'save'], array_map(strval(...), array_keys($this->files->in($this->home()."/$name")))) !== []) {
                $all[] = $name;
            }
        }

        return self::sorted($all);
    }

    /** The surface stands before the caves. @param list<string> $worlds @return list<string> */
    public static function sorted(array $worlds): array
    {
        usort($worlds, fn (string $one, string $other): int => [$one !== 'Master', $one] <=> [$other !== 'Master', $other]);

        return $worlds;
    }

    /** The world the console speaks to. Null: every program runs in the background, so none hears it. */
    public function heard(): ?string
    {
        if ($this->mode === 'script') {
            return $this->folders()[0] ?? 'Master';
        }

        return array_any($this->bound->commands, fn (array $one): bool => ! $one['behind']) ? $this->shards()[0] : null;
    }

    public function shard(string $name): string
    {
        throw_unless(self::named($name) && (in_array($name, $this->shards(), true) || in_array($name, $this->folders(), true)), new Refused('gone', 404));

        return $this->home()."/$name";
    }

    /** The folder of the game the mods lie in. */
    public function mods(): string
    {
        return ltrim($this->game().'/mods', '/');
    }

    /** The program lies in bin or bin64 of the game. */
    private function game(): string
    {
        $from = $this->mode === 'script' ? '' : $this->from(0);

        return preg_match('~^(.*?)/?bin(?:64)?$~', $from, $part) === 1 ? $part[1] : $from;
    }

    /** Where the newer mods of the Workshop lie, one folder for each world. @return list<string> */
    public function workshop(): array
    {
        $all = [];
        foreach ($this->shards() as $shard) {
            $said = $this->mode === 'script' ? '' : $this->bound->fill($this->bound->commands[0]['options']['ugc_directory'] ?? '');
            $root = $said === '' ? ltrim($this->game().'/ugc_mods', '/') : self::inside($said, $this->from(0));
            $root === null || $all[] = "$root/".basename($this->home())."/$shard/content/322330";
        }

        return $all;
    }
}
