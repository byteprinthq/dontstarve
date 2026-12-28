<?php

declare(strict_types=1);

namespace DontStarve;

/**
 * How one world is: worldgenoverride.lua and leveldataoverride.lua, read without running them. The game reads the second as the whole definition of a
 * world and puts the first over it at every start; what belongs to the map itself counts only when a new map is made.
 */
final class World
{
    public const array FILES = ['worldgenoverride.lua', 'leveldataoverride.lua'];

    /** Changes when somebody changes one of the files. */
    public readonly string $mark;

    /** The file this page changes. */
    public readonly string $file;

    /** A file that cannot be read without running it. */
    public readonly ?string $trouble;

    private readonly ?string $text;

    /** @var array<string, mixed>|null */
    private readonly ?array $page;

    /** @var list<string|int> where in the file the choices stand */
    private const array AT = ['overrides'];

    public function __construct(private readonly Place $place, public readonly string $shard, private readonly bool $main)
    {
        $home = $place->shard($shard);
        [$own, $level] = array_map(fn (string $file): ?string => Keep::read($place->files, "$home/$file"), self::FILES);
        $page = $own === null ? null : Lua::page($own);
        // "override_enabled = false" switches the first file off. Then the second one says how the world is, if it is there.
        $on = $own !== null && ! Lua::blank($own) && ($page === null || (Lua::find($page, ['override_enabled'])['value'] ?? null) === true);
        $second = ! $on && $level !== null;
        $this->file = self::FILES[$second ? 1 : 0];
        $this->text = $second ? $level : $own;
        $this->page = $second ? Lua::page($level) : $page;
        $this->trouble = $this->text !== null && $this->page === null && ! Lua::blank($this->text) ? $this->file : null;
        $this->mark = md5(serialize([$own, $level]));
    }

    /** Which kind of world: "c" for the caves, "f" for the surface. */
    public function kind(): string
    {
        $said = $this->at([...self::AT, 'location']) ?? $this->at(['location']);
        if (is_string($said)) {
            return $said === 'cave' ? 'c' : 'f';
        }
        $preset = $this->at(['worldgen_preset']) ?? $this->at(['preset']) ?? $this->at(['id']);

        return is_string($preset) ? (str_contains($preset, 'CAVE') ? 'c' : 'f') : (stripos($this->shard, 'cave') !== false ? 'c' : 'f');
    }

    /** @param list<string|int> $path */
    private function at(array $path): mixed
    {
        $found = Lua::find($this->page, $path);

        return $found === null || in_array($found['type'], ['table', 'other', 'nil'], true) ? null : $found['value'];
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        if ($this->trouble !== null) {
            return [];
        }
        $kind = $this->kind();
        $rows = [];
        foreach (Options::PRESETS[$kind] as $id => $choices) {
            // A whole definition of a world has no preset to choose.
            if ($this->file === self::FILES[0]) {
                $rows[] = $this->row($id, 'preset', $this->at([$id]) ?? $this->at(['preset']), $choices, '', true, $this->closed([$id]));
            }
        }
        $there = $held = $this->held();
        $path = fn (string $id): array => isset($held[$id]) ? end($held[$id]) : [...self::AT, $id];
        foreach (Options::all() as $id => $about) {
            $mine = str_contains($about['worlds'], $kind);
            if (! $mine && ! isset($there[$id])) {
                continue;
            }
            // Beside the main world the game does not listen to these; one that stands in the file is shown all the same.
            $led = $about['main'] && ! $this->main;
            if ($led && ! isset($there[$id])) {
                continue;
            }
            $rows[] = $this->row($id, $led || ! $mine ? 'other' : $about['group'], $this->at($path($id)), Options::KINDS[$about['kind']], $about['usual'], ! $led && $mine, $this->closed($path($id)));
            unset($there[$id]);
        }
        foreach (array_keys($there) as $id) {
            $value = $this->at($path((string) $id));
            $rows[] = $this->row((string) $id, 'other', $value, [], '', false, true);
        }

        return $rows;
    }

    /**
     * Every place an option stands in. Old files have it in tables of their own ("misc = { day = ... }"); the game still reads them, and
     * they win over "overrides".
     *
     * @return array<string, non-empty-list<list<string|int>>>
     */
    private function held(): array
    {
        $all = [];
        $old = $this->file === self::FILES[0] ? array_filter($this->page['items'] ?? [], fn (array $one): bool => is_string($one['key']) && ! in_array($one['key'], [...self::AT, 'presetdata'], true) && $one['value']['type'] === 'table') : [];
        foreach ([self::AT, ...array_map(fn (array $one): array => [$one['key']], array_values($old))] as $path) {
            $table = Lua::find($this->page, $path);
            foreach (($table['type'] ?? '') === 'table' ? $table['items'] : [] as $item) {
                is_string($item['key']) && $all[$item['key']][json_encode($path)] = [...$path, $item['key']];
            }
        }

        return array_map(array_values(...), $all);
    }

    /** @param list<string|int> $path */
    private function closed(array $path): bool
    {
        return in_array(Lua::find($this->page, $path)['type'] ?? '', ['table', 'other'], true);
    }

    /** @param list<string> $choices @return array<string, mixed> */
    private function row(string $id, string $group, mixed $value, array $choices, string $usual, bool $open, bool $closed): array
    {
        $said = is_bool($value) ? ($value ? 'true' : 'false') : ($value === null ? '' : (string) $value);
        $said === '' || $choices === [] || in_array($said, $choices, true) || $choices[] = $said;

        return ['id' => $id, 'group' => $group, 'value' => $said, 'choices' => $choices, 'usual' => $usual, 'open' => $open && ! $closed, 'closed' => $closed];
    }

    /**
     * From the form to the file, tried before anything happens. "" takes a choice away, so that the preset decides again.
     *
     * @param  array<string, mixed>  $values
     */
    public function plan(array $values): string
    {
        throw_if($this->trouble !== null, new Refused('lua', 422));
        $rows = array_column($this->rows(), null, 'id');
        $text = Lua::begun($this->text, "return {\n    override_enabled = true,\n    overrides = {\n    },\n}\n");
        $held = $this->held();
        foreach ($values as $id => $value) {
            $id = (string) $id;
            $row = $rows[$id] ?? throw new Refused('unknown', 422, ['name' => mb_substr($id, 0, 60)]);
            throw_unless($row['open'] && is_string($value) && ($value === '' || in_array($value, $row['choices'], true)), new Refused('value_of', 422, ['name' => $id]));
            foreach ($row['group'] === 'preset' ? [[$id]] : $held[$id] ?? [[...self::AT, $id]] as $path) {
                $text = $value === '' ? Lua::drop($text, $path) : Lua::set($text, $path, $value);
            }
        }
        // Without this word the game does not look at the rest of the file.
        if ($this->file === self::FILES[0] && (Lua::find(Lua::page($text), ['override_enabled'])['value'] ?? null) !== true) {
            $text = Lua::set($text, ['override_enabled'], true);
        }

        return $text;
    }

    /** @param array<string, string> $values @return array<string, string> what stands there now */
    public function was(array $values): array
    {
        $now = array_column($this->rows(), 'value', 'id');

        return array_map(strval(...), array_intersect_key($now, $values));
    }

    /** @param array<string, string> $values */
    public function write(array $values): void
    {
        Keep::change($this->place->files, 'world', [$this->place->shard($this->shard)."/$this->file" => $this->plan($values)]);
    }
}
