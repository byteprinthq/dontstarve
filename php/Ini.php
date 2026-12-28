<?php

declare(strict_types=1);

namespace DontStarve;

/**
 * cluster.ini and server.ini: "[NETWORK]" and "cluster_name = My world". Only the value of a line is ever replaced, so comments, spaces, order and
 * settings nobody here knows stay letter for letter. Names are the same in small and large letters, as the game reads them.
 */
final readonly class Ini
{
    /** @param array<string, string> $values "NETWORK.cluster_name" => value, the names as this page knows them or as the file writes them */
    private function __construct(public string $text, public array $values) {}

    /** Null: not a text the game could read either. */
    public static function read(string $text): ?self
    {
        if (strlen($text) > 200_000 || str_contains($text, "\0") || ! mb_check_encoding($text, 'UTF-8')) {
            return null;
        }
        $values = [];
        foreach (self::lines($text) as $line) {
            if (isset($line['key'])) {
                $values[$line['key']] = $line['value'];
            } elseif ($line['odd']) {
                return null;
            }
        }

        return new self($text, $values);
    }

    /** @return list<array{text: string, section: string, key?: string, value?: string, at?: int, odd: bool}> */
    private static function lines(string $text): array
    {
        $all = [];
        $section = '';
        foreach (preg_split('/(?<=\n)/', $text) ?: [] as $n => $line) {
            $bare = trim($n === 0 ? (string) preg_replace('/^\xEF\xBB\xBF/', '', $line) : $line);
            if (preg_match('/^\[([^\]]*)\]/', $bare, $part) === 1) {
                $section = strtoupper(trim($part[1]));
                $all[] = ['text' => $line, 'section' => $section, 'odd' => false];
            } elseif ($bare === '' || $bare[0] === ';' || $bare[0] === '#') {
                $all[] = ['text' => $line, 'section' => $section, 'odd' => false];
            } elseif (preg_match('/^\s*([^=\r\n]+?)[ \t]*=[ \t]*/', $line, $part) === 1) {
                $all[] = ['text' => $line, 'section' => $section, 'key' => Facts::named("$section.".trim($part[1])), 'value' => trim(substr($line, strlen($part[0]))), 'at' => strlen($part[0]), 'odd' => false];
            } else {
                $all[] = ['text' => $line, 'section' => $section, 'odd' => true];
            }
        }

        return $all;
    }

    public function value(string $id): ?string
    {
        return $this->values[$id] ?? null;
    }

    /** @param array<string, string> $new */
    public function with(array $new): self
    {
        foreach ($new as $value) {
            throw_if(preg_match('/[\x00-\x1f\x7f]/', $value) === 1 || trim($value) !== $value, new Refused('value', 422));
        }
        $lines = self::lines($this->text);
        $break = str_contains($this->text, "\r\n") ? "\r\n" : "\n";
        $left = $new;
        foreach ($lines as &$line) {
            if (isset($line['key'], $new[$line['key']])) {
                // A line that ends without a value may end without a space as well.
                $front = rtrim(substr($line['text'], 0, $line['at']), "\r\n");
                $line['text'] = $front.$new[$line['key']].(preg_match('/\r?\n$/D', $line['text'], $end) === 1 ? $end[0] : '');
                unset($left[$line['key']]);
            }
        }
        unset($line);
        foreach ($left as $id => $value) {
            [$section, $key] = explode('.', (string) $id, 2);
            // Behind the last line of its section that says something, so that the space before the next one stays.
            $at = null;
            foreach ($lines as $n => $line) {
                $line['section'] === $section && trim($line['text']) !== '' && $at = $n;
            }
            if ($at === null) {
                $end = $lines === [] ? '' : end($lines)['text'];
                $front = $end === '' || str_ends_with($end, "\n") ? '' : $break;
                $lines[] = ['text' => $front.(trim($this->text) === '' ? '' : $break)."[$section]$break", 'section' => $section, 'odd' => false];
                $at = count($lines) - 1;
            }
            str_ends_with($lines[$at]['text'], "\n") || $lines[$at]['text'] .= $break;
            array_splice($lines, $at + 1, 0, [['text' => "$key = $value$break", 'section' => $section, 'odd' => false]]);
        }
        $made = self::read(implode('', array_column($lines, 'text')));
        // Read once more: what was asked for is in it, and nothing else is another than before.
        $want = $new + $this->values;
        ksort($want);
        $got = $made->values ?? [];
        ksort($got);
        throw_unless($got === $want, new Refused('config_broken', 422));

        return $made;
    }
}
