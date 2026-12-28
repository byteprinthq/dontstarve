<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Support\Facades\Crypt;
use Pterodactyl\Models\User;

/** The settings of a server: cluster.ini for all its worlds, server.ini for each, and over them what the start command and the egg decide. */
final class Sheet
{
    /** "missing": no cluster.ini, "broken": one of the files cannot be read. */
    public readonly ?string $trouble;

    /** Changes when somebody changes one of the files. */
    public readonly string $mark;

    /** @var array<string, Ini|null> file => what it holds; "" is cluster.ini, otherwise the name of a world */
    private array $files = [];

    public function __construct(private readonly Place $place)
    {
        $texts = [];
        $trouble = null;
        foreach (['', ...$place->folders()] as $shard) {
            $text = $place->files->size($this->path($shard).'.new') !== null || $place->files->size($this->path($shard)) !== null ? Keep::read($place->files, $this->path($shard)) : null;
            $texts[$shard] = $text;
            $this->files[$shard] = $text === null ? null : Ini::read($text);
            $trouble ??= $text !== null && $this->files[$shard] === null ? 'broken' : null;
        }
        $this->trouble = $trouble ?? ($texts[''] === null ? 'missing' : null);
        $this->mark = md5(serialize($texts));
    }

    /** @return list<string> */
    public function shards(): array
    {
        return array_values(array_filter(array_map(strval(...), array_keys($this->files)), fn (string $one): bool => $one !== ''));
    }

    private function path(string $shard): string
    {
        return $this->place->home().($shard === '' ? '/cluster.ini' : "/$shard/server.ini");
    }

    /** "/NETWORK.cluster_name" and "Caves/NETWORK.server_port": the world, then the setting. @return array{string, string} */
    private static function parts(string $id): array
    {
        $part = explode('/', $id, 2);
        throw_unless(count($part) === 2, new Refused('unknown', 422, ['name' => mb_substr($id, 0, 60)]));

        return $part;
    }

    /** The name of a setting without the part of the file it stands in, as the words of the page have it. */
    public static function key(string $id): string
    {
        return (string) preg_replace('~^.*\.~', '', $id);
    }

    /** What counts for the game. */
    public function raw(string $id): ?string
    {
        [$shard, $key] = self::parts($id);
        $world = $shard === '' ? null : $shard;

        return $this->place->bound->value($this->path($shard), $world, $key) ?? ($this->files[$shard] ?? null)?->value($key);
    }

    public function number(string $id): ?int
    {
        $raw = $this->raw($id) ?? Facts::USUAL[self::parts($id)[1]] ?? null;

        return $raw !== null && preg_match('/^-?\d{1,9}$/D', trim($raw)) === 1 ? (int) $raw : null;
    }

    public function on(string $id): bool
    {
        return in_array(strtolower(trim((string) ($this->raw($id) ?? Facts::USUAL[self::parts($id)[1]] ?? ''))), ['true', '1'], true);
    }

    /** The world everybody comes into first, as far as it is run or lies here. */
    public function master(): ?string
    {
        $all = $this->shards();
        if (! $this->on('/SHARD.shard_enabled')) {
            return $this->place->heard() ?? $all[0] ?? 'Master';
        }

        return array_find($all, fn (string $one): bool => $this->on("$one/SHARD.is_master")) ?? (in_array('Master', $this->place->shards(), true) ? 'Master' : null);
    }

    /** Whether what is said in the console reaches the main world, which decides for all of them. */
    public function leads(): bool
    {
        $heard = $this->place->heard();

        return $heard !== null && ($heard === $this->master() || ($this->master() === null && ! str_contains(strtolower($heard), 'cave')));
    }

    /** @return list<array<string, mixed>> */
    public function rows(User $user): array
    {
        $rows = [];
        if (($this->files[''] ?? null) !== null) {
            $known = array_merge(...array_values(Facts::CLUSTER));
            foreach (array_unique([...$known, ...array_map(strval(...), array_keys($this->files['']->values))]) as $key) {
                $rows[] = $this->row('', $key, Facts::group($key), $user);
            }
        }
        foreach ($this->shards() as $shard) {
            foreach ($this->files[$shard] === null ? [] : array_unique([...Facts::SHARD, ...array_map(strval(...), array_keys($this->files[$shard]->values))]) as $key) {
                $rows[] = $this->row($shard, $key, in_array($key, Facts::SHARD, true) ? 'world' : 'silent', $user);
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function row(string $shard, string $key, string $group, User $user): array
    {
        $file = $this->path($shard);
        $world = $shard === '' ? null : $shard;
        $raw = $this->raw("$shard/$key");
        $kind = Facts::kind($key, (string) $raw);
        [$min, $max] = Facts::NUMBERS[$key] ?? [null, null];
        $choices = Facts::CHOICES[$key] ?? [];
        // A value the file holds and nobody here has heard of stays possible.
        $kind !== 'choice' || $raw === null || in_array($raw, $choices, true) || $choices[] = $raw;
        $usual = Facts::USUAL[$key] ?? null;
        $shut = $shard !== '' && in_array($key, Facts::SHUT, true);

        return ['id' => "$shard/$key", 'key' => self::key($key), 'shard' => $world, 'group' => $group, 'kind' => $kind, 'value' => $kind === 'secret' ? null : ($raw === null ? ($usual === null ? '' : self::shown($kind, $usual)) : self::shown($kind, $raw)), 'set' => (string) $raw !== '', 'there' => $raw !== null,
            'usual' => $usual === null ? null : self::shown($kind, $usual), 'same' => $raw === null || $usual === null || self::same($usual, $raw), 'min' => $min, 'max' => $max, 'choices' => $choices, 'open' => ! $shut && $this->place->bound->open($file, $world, $key, $user), 'bound' => $this->place->bound->has($file, $world, $key), 'shut' => $shut];
    }

    private static function shown(string $kind, string $raw): string|int|bool
    {
        return match ($kind) {
            'switch' => in_array(strtolower($raw), ['true', '1'], true),
            'whole' => preg_match('/^-?\d{1,15}$/D', $raw) === 1 ? (int) $raw : $raw,
            default => $raw,
        };
    }

    public static function same(?string $one, ?string $other): bool
    {
        return $one === $other || ($one !== null && $other !== null && preg_match('/^(true|false)$/i', $one) === 1 && strcasecmp($one, $other) === 0);
    }

    /** From the form to the file, or a refusal. */
    public function turn(string $id, mixed $value): string
    {
        throw_if($this->trouble !== null, new Refused($this->trouble === 'broken' ? 'config_broken' : 'never_started'));
        [$shard, $key] = self::parts($id);
        $known = $shard === '' ? Facts::group($key) !== 'silent' : in_array($key, Facts::SHARD, true);
        throw_if(($this->files[$shard] ?? null) === null || (! $known && $this->files[$shard]->value($key) === null), new Refused('unknown', 422, ['name' => mb_substr(self::key($key), 0, 60)]));
        throw_if($shard !== '' && in_array($key, Facts::SHUT, true), new Refused('shut', 422, ['name' => self::key($key)]));
        $now = $this->raw($id);
        $wrong = new Refused('value_of', 422, ['name' => self::key($key)]);
        switch (Facts::kind($key, (string) $now)) {
            case 'switch':
                throw_unless(is_bool($value), $wrong);

                return $value ? 'true' : 'false';
            case 'choice':
                throw_unless(is_string($value) && ($value === $now || in_array($value, Facts::CHOICES[$key], true)), $wrong);

                return $value;
            case 'whole':
                throw_unless(is_int($value), $wrong);
                [$min, $max] = Facts::NUMBERS[$key];
                throw_if($value < $min || $value > $max, new Refused('range', 422, ['name' => self::key($key), 'min' => $min, 'max' => $max]));

                return (string) $value;
            default:
                throw_unless(is_string($value) && mb_check_encoding($value, 'UTF-8') && mb_strlen($value) <= 500 && preg_match('/[\p{Cc}\x{2028}\x{2029}\x{202a}-\x{202e}\x{2066}-\x{2069}\x{fffe}\x{ffff}]/u', $value) === 0 && trim($value) === $value, $wrong);

                return $value;
        }
    }

    /**
     * What a change would write, tried before anything happens.
     *
     * @param  array<string, string>  $raws
     * @return array{texts: array<string, string>, variables: array<string, string>}
     */
    public function plan(array $raws, ?User $user): array
    {
        throw_if($this->trouble !== null, new Refused($this->trouble === 'broken' ? 'config_broken' : 'never_started'));
        $files = $variables = [];
        foreach ($raws as $id => $raw) {
            [$shard, $key] = self::parts((string) $id);
            $world = $shard === '' ? null : $shard;
            if ($this->place->bound->has($this->path($shard), $world, $key)) {
                $variables[$id] = $this->place->bound->fit($this->path($shard), $world, $key, $raw, $user);
            }
            throw_if(($this->files[$shard] ?? null) === null, new Refused('changed'));
            $files[$shard][$key] = $raw;
        }
        $texts = [];
        foreach ($files as $shard => $new) {
            $texts[$this->path((string) $shard)] = $this->files[$shard]->with($new)->text;
        }

        return ['texts' => $texts, 'variables' => $variables];
    }

    /** The same as work for a job, with what stood there when it was asked for. @param array<string, string> $raws @return array<string, mixed> */
    public function task(array $raws): array
    {
        $was = [];
        foreach (array_keys($raws) as $id) {
            $was[$id] = $this->raw((string) $id);
        }

        // There may be passwords among them, and jobs lie in the database of the panel.
        return ['type' => 'settings', 'sealed' => Crypt::encryptString(json_encode([$raws, $was], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE))];
    }

    /** @param array<string, string> $raws */
    public function write(array $raws, ?User $user): void
    {
        $plan = $this->plan($raws, $user);
        Keep::change($this->place->files, 'settings', $plan['texts']);
        foreach ($plan['variables'] as $id => $value) {
            [$shard, $key] = self::parts((string) $id);
            $this->place->bound->put($this->path($shard), $shard === '' ? null : $shard, $key, $value);
        }
    }
}
