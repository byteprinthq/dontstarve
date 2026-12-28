<?php

declare(strict_types=1);

namespace DontStarve;

/**
 * Reads the Lua files a server keeps its world and mods in, without ever running them: tables, strings, numbers, true and false. Anything else
 * (a sum, a function, a name) is kept as it stands and never changed. A change replaces only the letters of one value, so comments, order and
 * everything this does not understand stay letter for letter.
 */
final class Lua
{
    private const int LARGEST = 1_000_000;

    private const int DEEPEST = 40;

    private const string WORD = '[A-Za-z_][A-Za-z0-9_]*';

    private int $at = 0;

    /** Read for what can be shown only: a key that has to be worked out is stepped over instead of ending it all. */
    private bool $loose = false;

    /** @var array<string, array<string, mixed>|null> names of the file itself that stand for a plain value */
    private array $names = [];

    private function __construct(private readonly string $text) {}

    /**
     * A file that is one "return { ... }". Null: something else, which only a person can change.
     *
     * @return array<string, mixed>|null the table, see table()
     */
    public static function page(string $text): ?array
    {
        static $known = [];
        // Large ones would fill the memory.
        if (strlen($text) > 200_000) {
            return self::parsed($text);
        }
        if (! array_key_exists($text, $known)) {
            // One change needs two of them for each world.
            count($known) < 6 || $known = array_slice($known, -5, null, true);
            $known[$text] = self::parsed($text);
        }

        return $known[$text];
    }

    /** @return array<string, mixed>|null */
    private static function parsed(string $text): ?array
    {
        if (strlen($text) > self::LARGEST || ! mb_check_encoding($text, 'UTF-8')) {
            return null;
        }
        $lua = new self($text);
        try {
            $lua->front();
            $lua->space();
            if ($lua->word() !== 'return') {
                return null;
            }
            $lua->space();
            if ($lua->sign() !== '{') {
                return null;
            }
            $table = $lua->table(0);
            $lua->space();
            $lua->sign() === ';' && $lua->at++;
            $lua->space();

            return $lua->at === strlen($text) ? $table : null;
        } catch (Refused) {
            return null;
        }
    }

    /** Nothing in it but spaces and comments: for the game as if it were empty. */
    public static function blank(string $text): bool
    {
        $lua = new self($text);
        $lua->front();
        $lua->space();

        return $lua->at === strlen($text);
    }

    /** A file to go on from: the one that is there, or a first table behind the comments of one that says nothing. */
    public static function begun(?string $text, string $first): string
    {
        return match (true) {
            $text === null, trim($text) === '' => $first,
            self::blank($text) => $text.(str_ends_with($text, "\n") ? '' : "\n").$first,
            default => $text,
        };
    }

    /**
     * The plain values a file gives to names of its own at the outermost level, "name = 'A mod'", as a modinfo.lua does.
     *
     * @return array<string, mixed>
     */
    public static function globals(string $text): array
    {
        $found = [];
        if (strlen($text) > self::LARGEST) {
            return [];
        }
        $lua = new self(mb_scrub($text));
        str_starts_with($lua->text, "\xEF\xBB\xBF") && $lua->at = 3;
        $deep = 0;
        $before = '';
        $else = false;
        $lua->loose = true;
        $long = strlen($lua->text);
        try {
            while (true) {
                $lua->space();
                if ($lua->at >= $long) {
                    break;
                }
                $word = $lua->word();
                if ($word === null) {
                    $sign = $lua->sign();
                    if ($sign === '"' || $sign === "'" || ($sign === '[' && preg_match('/\G\[=*\[/', $lua->text, $part, 0, $lua->at) === 1)) {
                        $lua->string();
                    } elseif (preg_match('/\G\d[\w.]*/', $lua->text, $part, 0, $lua->at) === 1) {
                        $lua->at += strlen($part[0]);
                    } else {
                        $deep += match ($sign) {
                            '{', '(', '[' => 1, '}', ')', ']' => -1, default => 0
                        };
                        $lua->at++;
                    }
                    $before = (string) $sign;

                    continue;
                }
                if (in_array($word, ['function', 'do', 'then', 'repeat'], true)) {
                    // "elseif ... then" goes on with the same block, "for" and "while" are counted by their "do".
                    $deep += $word === 'then' && $else ? 0 : 1;
                    $else = $else && $word !== 'then';
                } elseif (in_array($word, ['end', 'until', 'elseif'], true)) {
                    $deep -= $word === 'elseif' ? 0 : 1;
                    $else = $word === 'elseif';
                } elseif ($deep === 0 && ! in_array($before, ['.', ':', ','], true)) {
                    $own = $before === 'local';
                    $lua->space();
                    if ($lua->sign() === '=' && ($lua->text[$lua->at + 1] ?? '') !== '=') {
                        $lua->at++;
                        $lua->space();
                        $value = $lua->value(0, true);
                        $lua->names[$word] = $value['type'] === 'other' ? null : $value;
                        unset($found[$word]);
                        $own || $value['type'] === 'other' || $found[$word] = self::plain($value);
                    }
                }
                $before = $word;
            }
        } catch (Refused) {
            // What was read until here is good.
        }

        return $found;
    }

    /** What a value is for PHP: a string, a number, true, false, null, or a list with "?" for what cannot be read. @param array<string, mixed> $node */
    public static function plain(array $node): mixed
    {
        if ($node['type'] !== 'table') {
            return $node['type'] === 'other' ? new Other : $node['value'];
        }
        $all = [];
        foreach ($node['items'] as $item) {
            $all[$item['key']] = self::plain($item['value']);
        }

        return $all;
    }

    /** The value at a path, the last one when a key stands there twice, as Lua does. @param array<string, mixed>|null $node @param list<string|int> $path @return array<string, mixed>|null */
    public static function find(?array $node, array $path): ?array
    {
        foreach ($path as $key) {
            if ($node === null || $node['type'] !== 'table') {
                return null;
            }
            $found = null;
            foreach ($node['items'] as $item) {
                $item['key'] === $key && $found = $item['value'];
            }
            $node = $found;
        }

        return $node;
    }

    /**
     * One value put at a path, with the tables above it where they are missing.
     *
     * @param list<string|int> $path
     */
    public static function set(string $text, array $path, string|int|float|bool $value): string
    {
        $page = self::page($text) ?? throw new Refused('lua', 422);
        $there = self::find($page, $path);
        if ($there !== null) {
            throw_if(in_array($there['type'], ['table', 'other'], true), new Refused('lua_value', 422, ['name' => (string) end($path)]));

            return self::sure($text, substr($text, 0, $there['from']).self::written($value).substr($text, $there['to']), $path, $value);
        }
        $deep = count($path) - 1;
        while ($deep > 0 && self::find($page, array_slice($path, 0, $deep)) === null) {
            $deep--;
        }
        $table = self::find($page, array_slice($path, 0, $deep));
        throw_unless($table['type'] === 'table', new Refused('lua_value', 422, ['name' => (string) $path[max(0, $deep - 1)]]));
        $new = self::written($value);
        foreach (array_reverse(array_slice($path, $deep + 1)) as $key) {
            $new = '{ '.self::named($key).$new.' }';
        }

        return self::sure($text, self::insert($text, $table, self::named($path[$deep]).$new), $path, $value);
    }

    /** @param array<string, mixed> $table */
    private static function insert(string $text, array $table, string $new): string
    {
        $end = $table['to'] - 1;
        $last = $table['items'] === [] ? null : end($table['items']);
        if ($last === null) {
            $inside = substr($text, $table['from'] + 1, $end - $table['from'] - 1);
            if (trim($inside) === '') {
                return substr($text, 0, $table['from'])."{ $new }".substr($text, $table['to']);
            }
        }
        // A comma goes right behind the last value: behind it there may be a comment.
        $comma = $last !== null && ! $last['parted'];
        $put = $comma ? substr($text, 0, $last['to']).','.substr($text, $last['to'], $end - $last['to']) : substr($text, 0, $end);
        $rest = substr($text, $end);
        if (! str_contains(substr($text, $table['from'], $end - $table['from']), "\n")) {
            return rtrim($put, " \t")." $new $rest";
        }
        $line = str_contains($text, "\r\n") ? "\r\n" : "\n";
        $tail = strrpos($put, "\n");
        $close = substr($put, $tail + 1);
        $room = '    ';
        if ($last !== null) {
            $begin = strrpos(substr($text, 0, $last['from']), "\n");
            $lead = substr($text, $begin === false ? 0 : $begin + 1, $last['from'] - ($begin === false ? 0 : $begin + 1));
            $room = trim($lead) === '' ? $lead : $room;
        }

        // The closing brace has a line of its own, or gets one.
        return trim($close) === '' ? substr($put, 0, $tail + 1)."$room$new,$line$close$rest" : "$put$line$room$new,$line$rest";
    }

    /** Takes a value away, everywhere it stands. @param list<string|int> $path */
    public static function drop(string $text, array $path): string
    {
        $key = array_pop($path);
        $page = self::page($text) ?? throw new Refused('lua', 422);
        $table = self::find($page, $path);
        if ($table === null || $table['type'] !== 'table') {
            return $text;
        }
        $made = $text;
        foreach (array_reverse($table['items'], true) as $item) {
            if ($item['key'] !== $key) {
                continue;
            }
            throw_if(is_int($key), new Refused('lua_value', 422, ['name' => (string) $key]));
            $from = $item['from'];
            $to = $item['end'];
            // A line that holds nothing else goes with it.
            $begin = strrpos(substr($made, 0, $from), "\n");
            $begin = $begin === false ? 0 : $begin + 1;
            if (trim(substr($made, $begin, $from - $begin)) === '' && preg_match('/\G[ \t]*\r?\n/', $made, $part, 0, $to) === 1) {
                $from = $begin;
                $to += strlen($part[0]);
            }
            $made = substr($made, 0, $from).substr($made, $to);
        }

        return self::sure($text, $made, [...$path, $key], null);
    }

    /** Read once more: what was asked for is in it, and nothing else is another than before. @param list<string|int> $path */
    private static function sure(string $before, string $after, array $path, string|int|float|bool|null $value): string
    {
        $old = self::flat(self::page($before));
        $new = self::page($after);
        throw_if($new === null, new Refused('lua', 422));
        $new = self::flat($new);
        $name = json_encode($path);
        throw_unless(($new[$name] ?? null) === ($value === null ? null : self::written($value)) || ($value !== null && isset($new[$name]) && self::alike($new[$name], $value)), new Refused('lua', 422));
        foreach ($old as $one => $raw) {
            $mine = $one === $name || ($value === null && str_starts_with($one, substr((string) $name, 0, -1).','));
            throw_unless($mine || ($new[$one] ?? null) === $raw, new Refused('lua', 422));
        }

        return $after;
    }

    private static function alike(string $raw, string|int|float|bool $value): bool
    {
        return is_string($value) ? $raw === self::written($value) : $raw === (string) json_encode($value);
    }

    /** Every value under its whole path, as it stands in the file. @param array<string, mixed> $node @param list<string|int> $path @return array<string, string> */
    private static function flat(array $node, array $path = []): array
    {
        if ($node['type'] !== 'table') {
            return [(string) json_encode($path) => $node['raw']];
        }
        // The last of two that have the same key is the one that counts.
        $all = $last = [];
        foreach ($node['items'] as $n => $item) {
            $last[json_encode($item['key'])] = $n;
        }
        foreach ($last as $n) {
            foreach (self::flat($node['items'][$n]['value'], [...$path, $node['items'][$n]['key']]) as $name => $raw) {
                $all[$name] = $raw;
            }
        }

        return $all;
    }

    /** Every plain value of a page, "overrides.day" => "longday". @return array<string, string>|null */
    public static function values(string $text): ?array
    {
        $page = self::page($text);
        if ($page === null) {
            return null;
        }
        $all = [];
        foreach (self::flat($page) as $path => $raw) {
            $all[implode('.', json_decode((string) $path, true))] = trim($raw, '"\'');
        }

        return $all;
    }

    /** Text as a Lua string that nothing can break out of: whatever ends a string or begins a sign of its own is written as a number. */
    public static function quote(string $text): string
    {
        return '"'.preg_replace_callback('/["\'\\\\\x00-\x1f\x7f\[\]]/', fn (array $one): string => sprintf('\\%03d', ord($one[0])), mb_scrub($text)).'"';
    }

    private static function written(string|int|float|bool $value): string
    {
        return is_string($value) ? (preg_match('/^[^"\\\\\x00-\x1f\x7f]*$/D', $value) === 1 ? "\"$value\"" : self::quote($value)) : (string) json_encode($value);
    }

    private static function named(string|int $key): string
    {
        if (is_string($key) && preg_match('/^"-?\d+"$/D', $key) === 1) {
            return "[$key] = ";
        }

        return (is_string($key) && preg_match('/^'.self::WORD.'$/D', $key) === 1 && ! in_array($key, self::KEPT, true) ? $key : '['.self::written($key).']').' = ';
    }

    private const array KEPT = ['and', 'break', 'do', 'else', 'elseif', 'end', 'false', 'for', 'function', 'if', 'in', 'local', 'nil', 'not', 'or', 'repeat', 'return', 'then', 'true', 'until', 'while'];

    /** Over what the game puts in front of files it wrote itself ("KLEI     1 return ...") and takes away again when it reads them. */
    private function front(): void
    {
        preg_match('/\G(?:\xEF\xBB\xBF)?(?:KLEI {5}1 )?/', $this->text, $part) === 1 && $this->at = strlen($part[0]);
    }

    /** Over spaces and comments. For Lua a comment ends at either sign of a line's end. */
    private function space(): void
    {
        while (preg_match('/\G(?:\s+|--(?!\[=*\[)[^\r\n]*)/', $this->text, $part, 0, $this->at) === 1 || preg_match('/\G--\[(=*)\[.*?\]\1\]/s', $this->text, $part, 0, $this->at) === 1) {
            $this->at += strlen($part[0]);
        }
    }

    private function sign(): ?string
    {
        return $this->text[$this->at] ?? null;
    }

    private function word(): ?string
    {
        if (preg_match('/\G'.self::WORD.'/', $this->text, $part, 0, $this->at) !== 1) {
            return null;
        }
        $this->at += strlen($part[0]);

        return $part[0];
    }

    private function string(): string
    {
        if (preg_match('/\G\[(=*)\[(.*?)\]\1\]/s', $this->text, $part, 0, $this->at) === 1) {
            $this->at += strlen($part[0]);

            return (string) preg_replace('/^\r?\n/', '', $part[2]);
        }
        if (preg_match('/\G(["\'])((?:\\\\(?:\r\n|.)|(?!\1)[^\\\\\n])*+)\1/s', $this->text, $part, 0, $this->at) !== 1) {
            throw new Refused('lua', 422);
        }
        $this->at += strlen($part[0]);

        return mb_scrub((string) preg_replace_callback('/\\\\(\d{1,3}|\r\n|.)/s', fn (array $one): string => ctype_digit($one[1]) ? chr(min(255, (int) $one[1]))
            : (['n' => "\n", 't' => "\t", 'r' => "\r", 'a' => "\x07", 'b' => "\x08", 'f' => "\x0c", 'v' => "\x0b"][$one[1]] ?? $one[1]), $part[2]));
    }

    /**
     * One value. "other": something to be worked out, which is only stepped over.
     *
     * @return array<string, mixed> type, value, raw, from, to; a table has items instead of a value
     */
    private function value(int $deep, bool $loose = false): array
    {
        $from = $this->at;
        $sign = $this->sign();
        $node = null;
        if ($sign === '{') {
            $node = $this->table($deep);
        } elseif ($sign === '"' || $sign === "'" || ($sign === '[' && preg_match('/\G\[=*\[/', $this->text, $part, 0, $this->at) === 1)) {
            $node = ['type' => 'string', 'value' => $this->string()];
        } elseif (preg_match('/\G-?\s*(?:0[xX][0-9a-fA-F]+|(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?)(?![\w.])/', $this->text, $part, 0, $this->at) === 1) {
            $this->at += strlen($part[0]);
            $plain = (string) preg_replace('/\s+/', '', $part[0]);
            $node = ['type' => 'number', 'value' => stripos($plain, '0x') !== false ? (int) hexdec(ltrim($plain, '-')) * ($plain[0] === '-' ? -1 : 1) : (preg_match('/^-?\d{1,15}$/D', $plain) === 1 ? (int) $plain : (float) $plain)];
        } else {
            $word = $this->word();
            $node = match (true) {
                $word === 'true', $word === 'false' => ['type' => 'bool', 'value' => $word === 'true'],
                $word === 'nil' => ['type' => 'nil', 'value' => null],
                $word !== null && ($this->names[$word] ?? null) !== null => $this->names[$word],
                default => null,
            };
        }
        $to = $this->at;
        $this->space();
        // Behind a plain value comes the next thing. If something else follows, it was only the beginning of a sum.
        $next = $this->sign();
        $over = $next === null || in_array($next, [',', ';', '}', ')'], true) || ($loose && preg_match('/\G(?!and\b|or\b|not\b)'.self::WORD.'/', $this->text, $part, 0, $this->at) === 1);
        if ($node !== null && $over) {
            $this->at = $to;

            return ['raw' => substr($this->text, $from, $to - $from), 'from' => $from, 'to' => $to] + $node;
        }
        $this->at = $from;
        $loose ? $this->rest() : $this->skip();

        return ['type' => 'other', 'value' => null, 'raw' => rtrim(substr($this->text, $from, $this->at - $from)), 'from' => $from, 'to' => $this->at];
    }

    /** To the end of a value inside of a table, over brackets, strings and whole functions. */
    private function skip(): void
    {
        $open = 0;
        $from = $this->at;
        while (true) {
            $this->space();
            $sign = $this->sign();
            throw_if($sign === null, new Refused('lua', 422));
            if ($open === 0 && in_array($sign, [',', ';', '}'], true)) {
                throw_if($this->at === $from, new Refused('lua', 422));

                return;
            }
            $word = $this->word();
            if ($word !== null) {
                $open += in_array($word, ['function', 'do', 'if', 'repeat'], true) ? 1 : (in_array($word, ['end', 'until'], true) ? -1 : 0);
            } elseif ($sign === '"' || $sign === "'" || ($sign === '[' && preg_match('/\G\[=*\[/', $this->text, $part, 0, $this->at) === 1)) {
                $this->string();
            } else {
                $open += match ($sign) {
                    '{', '(', '[' => 1, '}', ')', ']' => -1, default => 0
                };
                throw_if($open < 0, new Refused('lua', 422));
                $this->at++;
            }
        }
    }

    /** One step into a value that has to be worked out: what follows is looked at like everything else at the outermost level. */
    private function rest(): void
    {
        if ($this->sign() === '{') {
            $this->table(0);
        }
    }

    /** @return array<string, mixed> type "table", items: key, value, from, to (end of the value), end (with its comma), parted (has a comma) */
    private function table(int $deep): array
    {
        throw_if($deep > self::DEEPEST, new Refused('lua', 422));
        $from = $this->at++;
        $items = [];
        $next = 1;
        while (true) {
            $this->space();
            if ($this->sign() === '}') {
                $this->at++;

                return ['type' => 'table', 'items' => $items, 'raw' => '', 'from' => $from, 'to' => $this->at];
            }
            $begin = $this->at;
            $key = null;
            if ($this->sign() === '[' && preg_match('/\G\[=*\[/', $this->text, $part, 0, $this->at) !== 1) {
                $this->at++;
                $this->space();
                $said = $this->loose ? $this->worked() : null;
                $said ??= $this->sign() === '"' || $this->sign() === "'" ? $this->string() : (preg_match('/\G-?\d{1,15}(?=\s*\])/', $this->text, $part, 0, $this->at) === 1 ? $this->whole($part[0]) : throw new Refused('lua', 422));
                $this->space();
                throw_unless($this->sign() === ']', new Refused('lua', 422));
                $this->at++;
                $this->space();
                throw_unless($this->sign() === '=', new Refused('lua', 422));
                $this->at++;
                // PHP takes "12" for 12; for Lua they are two keys.
                $key = is_string($said) && preg_match('/^-?\d+$/D', $said) === 1 ? "\"$said\"" : $said;
            } elseif (preg_match('/\G('.self::WORD.')\s*=(?!=)/', $this->text, $part, 0, $this->at) === 1) {
                throw_if(in_array($part[1], self::KEPT, true), new Refused('lua', 422));
                $this->at += strlen($part[0]);
                $key = $part[1];
            }
            $this->space();
            $value = $this->value($deep + 1);
            $to = $this->at;
            $this->space();
            $parted = in_array($this->sign(), [',', ';'], true);
            throw_unless($parted || $this->sign() === '}', new Refused('lua', 422));
            $parted && $this->at++;
            $items[] = ['key' => $key ?? $next++, 'value' => $value, 'from' => $begin, 'to' => $value['to'], 'end' => $parted ? $this->at : $to, 'parted' => $parted];
        }
    }

    private function whole(string $digits): int
    {
        $this->at += strlen($digits);

        return (int) $digits;
    }

    /** Over a key that is a name or a sum, "[zh] = ", to its bracket. Null: it is a plain one. A name no option can have stands for it. */
    private function worked(): ?string
    {
        if (preg_match('/\G(?:-?\d{1,15}\s*\]|["\'])/', $this->text, $part, 0, $this->at) === 1) {
            $from = $this->at;
            $plain = ! in_array($part[0], ['"', "'"], true) || ($this->string() !== null && preg_match('/\G\s*\]/', $this->text, $part, 0, $this->at) === 1);
            $this->at = $from;
            if ($plain) {
                return null;
            }
        }
        $from = $this->at;
        for ($open = 0; $open > 0 || $this->sign() !== ']'; $this->space()) {
            $sign = $this->sign() ?? throw new Refused('lua', 422);
            if ($sign === '"' || $sign === "'" || ($sign === '[' && preg_match('/\G\[=*\[/', $this->text, $part, 0, $this->at) === 1)) {
                $this->string();
            } else {
                $open += match ($sign) {
                    '{', '(', '[' => 1, '}', ')', ']' => -1, default => 0
                };
                $this->at++;
            }
        }

        return "\0$from";
    }

    /**
     * The mods a dedicated_server_mods_setup.lua names, in calls that stand by themselves.
     *
     * @return array{mods: list<string>, collections: list<string>}
     */
    public static function calls(string $text): array
    {
        $all = ['mods' => [], 'collections' => []];
        foreach (self::told($text) as [$name, $id]) {
            $all[$name === 'ServerModSetup' ? 'mods' : 'collections'][] = $id;
        }

        return array_map(fn (array $ids): array => array_values(array_unique($ids)), $all);
    }

    /** @return list<array{string, string, int, int}> name, id, from, to */
    private static function told(string $text): array
    {
        $lua = new self($text);
        $found = [];
        $long = strlen($text);
        while ($lua->at < $long) {
            $lua->space();
            if (preg_match('/\G(ServerModSetup|ServerModCollectionSetup)\s*(\(?)\s*(["\'])(\d{1,20})\3\s*(\)?)[ \t]*;?/', $text, $part, 0, $lua->at) === 1 && ($part[2] === '(') === ($part[5] === ')')) {
                $found[] = [$part[1], $part[4], $lua->at, $lua->at + strlen($part[0])];
                $lua->at += strlen($part[0]);
            } elseif (preg_match('/\G["\']|\G\[=*\[/', $text, $part, 0, $lua->at) === 1) {
                try {
                    $lua->string();
                } catch (Refused) {
                    break;
                }
            } elseif ($lua->word() === null) {
                $lua->at++;
            }
        }

        return $found;
    }

    public static function call(string $text, string $id, bool $there): string
    {
        $told = array_filter(self::told($text), fn (array $one): bool => $one[0] === 'ServerModSetup' && $one[1] === $id);
        if ($there) {
            $line = str_contains($text, "\r\n") ? "\r\n" : "\n";

            return $told !== [] ? $text : ($text === '' || str_ends_with($text, "\n") ? $text : $text.$line)."ServerModSetup(\"$id\")$line";
        }
        foreach (array_reverse($told) as [, , $from, $to]) {
            $begin = strrpos(substr($text, 0, $from), "\n");
            $begin = $begin === false ? 0 : $begin + 1;
            if (trim(substr($text, $begin, $from - $begin)) === '' && preg_match('/\G[ \t]*(?:\r?\n|$)/D', $text, $part, 0, $to) === 1) {
                $from = $begin;
                $to += strlen($part[0]);
            }
            $text = substr($text, 0, $from).substr($text, $to);
        }

        return $text;
    }
}
