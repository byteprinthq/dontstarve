<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

/**
 * Speaks to the running game through the console of the panel, which takes Lua. So nothing a person writes ever becomes a part of a command but as a
 * string that is written with numbers for every sign that could end it. The answers were read in the game's own scripts, not on a real server, so they
 * are read tolerantly, and what was not understood is shown as the game said it.
 */
final readonly class Game
{
    /** Some eggs put the name of the world in front, the game itself the time since its start. */
    private const string FRONT = '/^\s*(?:\[ ([\w .-]{1,60}) \] )?(?:\[\d\d:\d\d:\d\d\]: ?)?/';

    private const int REMEMBER = 45;

    private const int NAMES = 2_592_000;

    /** Who is on, and one line with the day, the season, the days it still lasts, the time of day and how many other worlds are connected. */
    private const string QUESTION = 'c_listplayers() local s,n=TheWorld and TheWorld.state or {},0 for _ in pairs(ShardList or {}) do n=n+1 end print("blox".."ent",s.cycles,s.season,s.remainingdaysinseason,s.phase,n)';

    public function __construct(private Server $server, private Console $console) {}

    /**
     * Asked at most every 45 seconds, whoever looks: each question is a line in the console.
     *
     * @return array{players: list<array{id: string, name: string, as: string, admin: bool}>|null, day: int|null, season: string|null, left: int|null, phase: string|null, others: int|null, raw: list<string>, at: int}
     */
    public function look(bool $fresh = false): array
    {
        $key = 'dontstarve:look:'.$this->server->id;
        $known = $fresh ? null : Cache::get($key);
        if (is_array($known)) {
            return $known;
        }
        $raw = [];
        $look = $this->console->ask(self::QUESTION, function (array $lines) use (&$raw): ?array {
            $raw = $lines;

            return self::read($lines);
        });
        $look = ($look ?? ['players' => null, 'day' => null, 'season' => null, 'left' => null, 'phase' => null, 'others' => null]) + ['raw' => $look === null ? self::answer($raw) : [], 'at' => time()];
        Cache::put($key, $look, self::REMEMBER);
        if (($look['players'] ?? []) !== []) {
            // The lists of the game hold only ids. Who it was is remembered for a month.
            $names = 'dontstarve:names:'.$this->server->id;
            Cache::put($names, array_slice(array_column($look['players'], 'name', 'id') + (array) Cache::get($names, []), 0, 500, true), self::NAMES);
        }

        return $look;
    }

    /** @return array<string, string> id => name, of people seen here in the last month */
    public static function names(Server $server): array
    {
        return array_filter((array) Cache::get('dontstarve:names:'.$server->id, []), is_string(...));
    }

    public function forget(): void
    {
        Cache::forget('dontstarve:look:'.$this->server->id);
    }

    /** A line without what stands in front of it. */
    public static function bare(string $line): string
    {
        return (string) preg_replace(self::FRONT, '', $line);
    }

    /**
     * "*[1] (KU_abc) Name <wilson>" for each player, a star for administrators, and our own line at the end. What people write in the chat begins with
     * "[Say]" and is never taken for an answer.
     *
     * @param  list<string>  $lines
     * @return array<string, mixed>|null null: the end of the answer is not there yet
     */
    public static function read(array $lines): ?array
    {
        $all = [];
        foreach ($lines as $line) {
            // The star stands where otherwise a space is.
            $bare = self::bare($line);
            if (preg_match('/^\s?(\*?)\s?\[\d{1,4}\] \(((?:KU|OU)_[\w-]{1,60})\) (.*) <([^<>]*)>\s*$/u', $bare, $part) === 1) {
                $all[$part[2]] = ['id' => $part[2], 'name' => mb_substr(trim($part[3]), 0, 100), 'as' => preg_match('/^\w{1,40}$/D', $part[4]) === 1 && $part[4] !== 'nil' ? $part[4] : '', 'admin' => $part[1] === '*'];
            // The second name is what our question printed until 1.0.0: it may still stand in the console.
            } elseif (preg_match('/^(?:bloxent|byteprint)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\d{1,4})\s*$/', $bare, $part) === 1) {
                $day = preg_match('/^\d{1,7}$/D', $part[1]) === 1 ? (int) $part[1] + 1 : null;

                return ['players' => array_values($all), 'day' => $day, 'season' => in_array($part[2], ['autumn', 'winter', 'spring', 'summer'], true) ? $part[2] : null, 'left' => preg_match('/^\d{1,5}$/D', $part[3]) === 1 ? (int) $part[3] : null,
                    'phase' => in_array($part[4], ['day', 'dusk', 'night'], true) ? $part[4] : null, 'others' => (int) $part[5]];
            }
        }

        return null;
    }

    /**
     * What a person may read of an answer: without our own command and without the addresses of players.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    public static function answer(array $lines): array
    {
        $own = array_filter($lines, fn (string $line): bool => trim(self::bare($line)) !== '' && ! str_contains($line, 'RemoteCommandInput') && ! str_contains($line, '"blox".."ent"') && ! str_contains($line, '"byte".."print"'));

        return array_slice(array_values(array_map(fn (string $line): string => mb_substr((string) preg_replace('/\b\d{1,3}(?:\.\d{1,3}){3}\b/', '...', $line), 0, 400), $own)), -20);
    }

    public function say(string $text): void
    {
        $this->console->say('c_announce('.Lua::quote(Say::clean($text)).')');
    }

    public function save(): void
    {
        $this->console->say('c_save()');
    }

    public function leave(): void
    {
        $this->console->say('c_shutdown()');
    }

    /** Whether the game says that it goes back. */
    public function rollback(int $count): bool
    {
        return $this->heard('c_rollback('.max(1, $count).')', '/Received world rollback request/');
    }

    public function regenerate(): bool
    {
        return $this->heard('c_regenerateworld()', '/Received world reset request/');
    }

    private function heard(string $command, string $sign): bool
    {
        $this->forget();

        return $this->console->ask($command, fn (array $lines): ?bool => array_any($lines, fn (string $line): bool => preg_match($sign, self::bare($line)) === 1) ? true : null, 10) === true;
    }

    /** $seconds null: for good. @return list<string> */
    public function ban(string $id, ?int $seconds): array
    {
        $this->forget();
        throw_unless(preg_match(People::ID, $id) === 1, new Refused('no_account', 422));

        return self::answer($this->console->tell($seconds === null ? 'TheNet:Ban('.Lua::quote($id).')' : 'TheNet:BanForTime('.Lua::quote($id).','.$seconds.')'));
    }

    /** @return list<string> */
    public function kick(string $id): array
    {
        $this->forget();
        throw_unless(preg_match(People::ID, $id) === 1, new Refused('no_account', 422));

        return self::answer($this->console->tell('TheNet:Kick('.Lua::quote($id).')'));
    }

    /** Whether the game seems to say no. @param list<string> $answer */
    public static function doubt(array $answer): bool
    {
        return array_any($answer, fn (string $line): bool => preg_match('/\[string "|attempt to |error|not found|invalid/i', self::bare($line)) === 1);
    }

    /**
     * Known troubles in what the console shows, as the words of Checks. Only lines of the programs themselves: a line of the chat says nothing.
     *
     * @param  list<string>  $lines
     * @return array<string, string> word => what it names
     */
    public static function troubles(array $lines): array
    {
        $found = [];
        foreach ($lines as $line) {
            $bare = self::bare($line);
            if (preg_match('/^\[(?:Say|Whisper|Announcement|Join Announcement|Leave Announcement|Death Announcement|Resurrect Announcement|Roll Announcement|Vote Announcement|Skin Announcement)\]/', $bare) === 1) {
                continue;
            }
            foreach (['token_expired' => '/E_EXPIRED_TOKEN/', 'token_refused' => '/E_INVALID_TOKEN/', 'token_missing' => '/No auth token could be found/i', 'port_taken' => '/SOCKET_PORT_ALREADY_IN_USE|Address already in use/i', 'mods_setup' => '/Failure to load dedicated_server_mods_setup\.lua/',
                'mods_list' => '/ERROR: Failed to (?:load|run code from) modoverrides\.lua/', 'mod_failed' => '/^Disabling (.{1,120}) because it had an error/', 'mod_error' => '/^Mod: (.{1,120}?)\s+Error loading mod!/', 'world_file' => '/ERROR: Failed to load \.\.\/(\w+\.lua)/'] as $word => $sign) {
                if (preg_match($sign, $bare, $part) === 1) {
                    $found[$word === 'mod_error' ? 'mod_failed' : $word] = trim($part[1] ?? '');
                }
            }
        }

        return $found;
    }

    /** How the other worlds came and went last, from the game's own lines. @param list<string> $lines @return array<string, bool> name => connected */
    public static function connected(array $lines): array
    {
        $all = [];
        foreach ($lines as $line) {
            if (preg_match('/^World \d+\((.{1,60})\) is now (connected|disconnected)\s*$/', self::bare($line), $part) === 1) {
                $all[$part[1]] = $part[2] === 'connected';
            }
        }

        return $all;
    }
}
