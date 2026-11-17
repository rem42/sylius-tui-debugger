<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Inspector;

/**
 * Turns arbitrary configuration values into nested arrays of scalars,
 * so every collector produces data that can be dumped as YAML or JSON.
 */
final class Normalizer
{
    private const int MAX_DEPTH = 8;

    public static function normalize(mixed $value, int $depth = 0): mixed
    {
        if ($value === null || \is_scalar($value)) {
            return $value;
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if ($value instanceof \UnitEnum) {
            return $value->name;
        }

        if ($value instanceof \Closure) {
            return 'Closure';
        }

        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        if (\is_object($value)) {
            return $value::class;
        }

        if (! \is_array($value)) {
            return get_debug_type($value);
        }

        if ($depth >= self::MAX_DEPTH) {
            return '…';
        }

        $normalized = [];
        foreach ($value as $key => $item) {
            $normalized[$key] = self::normalize($item, $depth + 1);
        }

        return $normalized;
    }

    /**
     * Normalizes an array and drops null / empty-array entries at the top level.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    public static function compact(array $data): array
    {
        /** @var array<array-key, mixed> $normalized */
        $normalized = self::normalize($data);

        return array_filter($normalized, static fn (mixed $value): bool => $value !== null && $value !== []);
    }
}
