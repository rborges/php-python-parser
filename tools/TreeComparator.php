<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Tools;

/** Finds the first difference between a tree written by an oracle and one from NodeDumper. */
final class TreeComparator
{
    /** Path and values of the first difference, or null when the trees are the same. */
    public static function difference(mixed $expected, mixed $actual, string $path = ''): ?string
    {
        if (is_array($expected) && is_array($actual)) {
            $keys = array_keys($expected + $actual);
            foreach ($keys as $key) {
                if (!array_key_exists($key, $expected) || !array_key_exists($key, $actual)) {
                    return "$path.$key exists on one side only";
                }
                $difference = self::difference($expected[$key], $actual[$key], "$path.$key");
                if ($difference !== null) {
                    return $difference;
                }
            }

            return null;
        }
        if ($expected === $actual || self::matchesNamedEscape($expected, $actual)) {
            return null;
        }

        return sprintf('%s expected %s, actual %s', $path, self::show($expected), self::show($actual));
    }

    /** `\N{NAME}` is kept as written by the library; Python turns it into one character. */
    private static function matchesNamedEscape(mixed $expected, mixed $actual): bool
    {
        if (!is_string($expected) || !is_string($actual) || !str_contains($actual, '\N{')) {
            return false;
        }
        $parts = preg_split('/\\\\N\{[^{}]+\}/', $actual) ?: [];
        $pattern = implode('.{1,4}', array_map(static fn (string $part): string => preg_quote($part, '/'), $parts));

        return preg_match('/\A' . $pattern . '\z/su', $expected) === 1;
    }

    private static function show(mixed $value): string
    {
        return substr((string) json_encode($value), 0, 200);
    }
}
