<?php

declare(strict_types=1);

namespace DontStarve;

/**
 * Mods of the Workshop. dedicated_server_mods_setup.lua names what the server fetches, modoverrides.lua of each world what is switched on and how it is
 * set. This page keeps the lists of all worlds here alike; none of the files is ever run.
 */
final readonly class Mods
{
    /** @var array<string, string|null> world => modoverrides.lua */
    private array $lists;

    private ?string $setup;

    /** @var list<string> files that cannot be read without running them */
    public array $trouble;

    public string $mark;

    public function __construct(private Place $place)
    {
        $lists = $trouble = [];
        foreach (array_unique([...$place->shards(), ...$place->folders()]) as $shard) {
            $lists[$shard] = Keep::read($place->files, $this->path($shard));
            if ($lists[$shard] !== null && Lua::page($lists[$shard]) === null && ! Lua::blank($lists[$shard])) {
                $trouble[] = "$shard/modoverrides.lua";
            }
        }
        $this->lists = $lists;
        $this->setup = Keep::read($place->files, $this->path(null));
        $this->trouble = $trouble;
        $this->mark = md5(serialize([$lists, $this->setup]));
    }

    private function path(?string $shard): string
    {
        return $shard === null ? $this->place->mods().'/dedicated_server_mods_setup.lua' : $this->place->shard($shard).'/modoverrides.lua';
    }

    /** What is known only from the files, without asking anybody. @return list<string> the names in modoverrides.lua, "workshop-1" and folders of own mods */
    public function names(): array
    {
        $all = array_map(fn (string $id): string => "workshop-$id", Lua::calls($this->setup ?? '')['mods']);
        foreach ($this->lists as $text) {
            foreach (Lua::page($text ?? '')['items'] ?? [] as $item) {
                is_string($item['key']) && $item['value']['type'] === 'table' && self::named($item['key']) && $all[] = $item['key'];
            }
        }

        return array_values(array_unique($all));
    }

    public static function named(string $name): bool
    {
        return preg_match('~^[\w][\w .()\[\]+-]{0,99}$~Du', $name) === 1 && ! str_contains($name, '..');
    }

    public static function number(string $name): ?string
    {
        return preg_match('/^workshop-(\d{1,15})$/D', $name, $part) === 1 ? $part[1] : null;
    }

    /** @return array<string, bool|null> world => on, off, or not named there */
    private function on(string $name): array
    {
        return array_map(fn (?string $text): ?bool => ($found = Lua::find(Lua::page($text ?? ''), [$name])) === null ? null : (Lua::find($found, ['enabled'])['value'] ?? null) === true, $this->lists);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $names = $this->names();
        throw_if(count($names) > 400, new Refused('too_many'));
        $steam = Workshop::about(array_values(array_filter(array_map(self::number(...), $names))));
        $fetched = Lua::calls($this->setup ?? '')['mods'];
        $all = [];
        foreach ($names as $name) {
            $id = self::number($name);
            $on = $this->on($name);
            $states = array_unique(array_map(fn (?bool $one): bool => $one === true, array_values($on)));
            $folder = $this->folder($name);
            $about = $id === null ? null : $steam[$id] ?? null;
            $all[] = ['name' => $name, 'id' => $id, 'title' => $about['name'] ?? null, 'on' => in_array(true, $states, true), 'alike' => count($states) < 2, 'side' => $about['side'] ?? null, 'known' => $id === null || ! array_key_exists($id, $steam) || $steam[$id] !== null, 'fits' => $about['fits'] ?? true,
                'updated' => $about['updated'] ?? null, 'fetched' => $id === null || in_array($id, $fetched, true), 'here' => $folder !== null];
        }
        usort($all, fn (array $one, array $other): int => [! $one['on'], mb_strtolower($one['title'] ?? $one['name'])] <=> [! $other['on'], mb_strtolower($other['title'] ?? $other['name'])]);

        return $all;
    }

    /** @return list<string> */
    public function collections(): array
    {
        return Lua::calls($this->setup ?? '')['collections'];
    }

    private function folder(string $name): ?string
    {
        $id = self::number($name);
        foreach (["{$this->place->mods()}/$name", ...($id === null ? [] : array_map(fn (string $home): string => "$home/$id", $this->place->workshop()))] as $path) {
            if ($this->place->files->size("$path/modinfo.lua") !== null) {
                return $path;
            }
        }

        return null;
    }

    /**
     * What can be set in a mod, from its own modinfo.lua as far as it stands there in plain values.
     *
     * @return array{title: string|null, version: string|null, both: bool|null, here: bool, options: list<array<string, mixed>>, part: bool}
     */
    public function options(string $name): array
    {
        throw_unless(in_array($name, $this->names(), true), new Refused('gone', 404));
        $folder = $this->folder($name);
        $info = $folder === null ? [] : Lua::globals($this->place->files->text("$folder/modinfo.lua", 500_000) ?? '');
        $set = $this->set($name);
        $options = [];
        $part = $folder !== null && ! array_key_exists('configuration_options', $info) && str_contains((string) $this->place->files->text("$folder/modinfo.lua", 500_000), 'configuration_options');
        foreach (is_array($info['configuration_options'] ?? null) ? $info['configuration_options'] : [] as $one) {
            $key = is_array($one) ? $one['name'] ?? null : null;
            if (! is_string($key) || $key === '') {
                // A title between the options has an empty name; anything else could not be read.
                $part = $part || ! is_array($one) || $key instanceof Other;

                continue;
            }
            $choices = [];
            foreach (is_array($one['options'] ?? null) ? $one['options'] : [] as $each) {
                if (is_array($each) && (is_scalar($each['data'] ?? null))) {
                    $choices[] = ['label' => self::word($each['description'] ?? null) ?? (string) json_encode($each['data'], JSON_UNESCAPED_UNICODE), 'data' => $each['data']];
                }
            }
            $usual = $one['default'] ?? null;
            $now = $set[$key] ?? (is_scalar($usual) ? $usual : null);
            // Only a title, or a value that would have to be worked out.
            if (count($choices) < 2 && ! isset($set[$key])) {
                $part = $part || ($one['options'] ?? null) instanceof Other;

                continue;
            }
            $options[] = ['name' => $key, 'label' => self::word($one['label'] ?? null) ?? $key, 'about' => self::word($one['hover'] ?? null), 'value' => is_scalar($now) ? $now : null, 'usual' => is_scalar($usual) ? $usual : null, 'choices' => $choices, 'open' => $choices !== [] && ! (($set[$key] ?? null) instanceof Other) && ! is_array($set[$key] ?? null)];
            unset($set[$key]);
        }
        foreach ($set as $key => $value) {
            // Set in the file, but the mod is not here yet or does not say what it means.
            $options[] = ['name' => (string) $key, 'label' => (string) $key, 'about' => null, 'value' => is_scalar($value) ? $value : null, 'usual' => null, 'choices' => [], 'open' => false];
        }

        return ['title' => self::word($info['name'] ?? null), 'version' => self::word($info['version'] ?? null), 'both' => is_bool($info['all_clients_require_mod'] ?? null) ? $info['all_clients_require_mod'] : null, 'here' => $folder !== null, 'options' => array_slice($options, 0, 300), 'part' => $part];
    }

    private static function word(mixed $word): ?string
    {
        $word = is_string($word) || is_int($word) || is_float($word) ? Say::clean((string) $word) : '';

        return $word === '' ? null : $word;
    }

    /** @return array<string, mixed> what modoverrides.lua of the first world sets */
    private function set(string $name): array
    {
        foreach ($this->lists as $text) {
            $found = Lua::find(Lua::page($text ?? ''), [$name, 'configuration_options']);
            if ($found !== null && $found['type'] === 'table') {
                return array_filter(Lua::plain($found), is_string(...), ARRAY_FILTER_USE_KEY);
            }
        }

        return [];
    }

    /**
     * What a change would write, in every world alike. Tried before anything happens.
     *
     * @param  array{add?: list<string>, drop?: list<string>, on?: array<string, bool>, set?: array<string, array<string, scalar>>}  $want
     * @return array<string, string>
     */
    public function plan(array $want): array
    {
        throw_if($this->trouble !== [], new Refused('lua_mods', 422, ['name' => $this->trouble[0] ?? '']));
        $lists = array_map(fn (?string $text): string => Lua::begun($text, "return {\n}\n"), $this->lists);
        $setup = $this->setup ?? '';
        $names = $this->names();
        foreach ($want['add'] ?? [] as $id) {
            throw_unless(Workshop::number($id), new Refused('mod_number', 422));
            $setup = Lua::call($setup, $id, true);
            $lists = array_map(fn (string $text): string => Lua::set($text, ["workshop-$id", 'enabled'], true), $lists);
        }
        foreach ($want['drop'] ?? [] as $name) {
            throw_unless(in_array($name, $names, true), new Refused('gone', 404));
            $setup = self::number($name) === null ? $setup : Lua::call($setup, (string) self::number($name), false);
            $lists = array_map(fn (string $text): string => Lua::drop($text, [$name]), $lists);
        }
        foreach ($want['on'] ?? [] as $name => $on) {
            throw_unless(in_array((string) $name, $names, true) && is_bool($on), new Refused('gone', 404));
            // One that the server never fetched would do nothing.
            $id = self::number((string) $name);
            $on && $id !== null && $setup = Lua::call($setup, $id, true);
            $lists = array_map(fn (string $text): string => ! $on && Lua::find(Lua::page($text), [(string) $name]) === null ? $text : Lua::set($text, [(string) $name, 'enabled'], $on), $lists);
        }
        foreach ($want['set'] ?? [] as $name => $values) {
            $known = array_column($this->options((string) $name)['options'], null, 'name');
            foreach ($values as $key => $value) {
                $row = $known[$key] ?? null;
                throw_unless($row !== null && $row['open'] && array_any($row['choices'], fn (array $one): bool => $one['data'] === $value || (is_numeric($value) && ! is_string($value) && is_numeric($one['data']) && ! is_string($one['data']) && (float) $one['data'] === (float) $value)), new Refused('value_of', 422, ['name' => (string) ($row['label'] ?? $key)]));
                $lists = array_map(fn (string $text): string => Lua::set($text, [(string) $name, 'configuration_options', (string) $key], $value), $lists);
            }
        }
        $all = $setup === ($this->setup ?? '') ? [] : [$this->path(null) => $setup];
        foreach ($lists as $shard => $text) {
            $text === ($this->lists[$shard] ?? "return {\n}\n") || $all[$this->path((string) $shard)] = $text;
        }

        return $all;
    }

    /** @param array<string, mixed> $want */
    public function write(array $want): void
    {
        Keep::change($this->place->files, 'mods', $this->plan($want));
    }
}
