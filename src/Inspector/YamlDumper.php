<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Inspector;

/**
 * Minimal YAML-style dumper for display purposes (not meant to be parsed back).
 */
final class YamlDumper
{
    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<string>
     */
    public static function dump(array $data, int $indent = 0): array
    {
        if ($data === []) {
            return [str_repeat(' ', $indent) . '~'];
        }

        $lines = [];
        $pad = str_repeat(' ', $indent);
        $isList = array_is_list($data);

        foreach ($data as $key => $value) {
            $prefix = $isList ? '- ' : $key . ': ';

            if (\is_array($value) && $value !== []) {
                if ($isList) {
                    $nested = self::dump($value, $indent + 2);
                    $nested[0] = $pad . '- ' . ltrim($nested[0]);
                    array_push($lines, ...$nested);
                } else {
                    $lines[] = $pad . $key . ':';
                    array_push($lines, ...self::dump($value, $indent + 2));
                }

                continue;
            }

            $lines[] = $pad . $prefix . self::scalar($value);
        }

        return $lines;
    }

    private static function scalar(mixed $value): string
    {
        return match (true) {
            $value === null => '~',
            $value === [] => '[]',
            $value === true => 'true',
            $value === false => 'false',
            \is_int($value), \is_float($value) => (string) $value,
            \is_string($value) => $value === '' ? "''" : str_replace(["\r\n", "\n", "\r", "\t"], [' ', ' ', ' ', ' '], $value),
            default => get_debug_type($value),
        };
    }
}
