<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace Erikwang2013\Encryptable\Support;

use InvalidArgumentException;

/**
 * Normalizes {@code previous_keys} / {@code ENCRYPTION_PREVIOUS_KEYS} from env or config.
 */
final class PreviousKeysParser
{
    // Pinned charlist: PHP 8.6 adds \f to trim()'s default, which would alter raw key bytes.
    private const TRIM_CHARS = " \t\n\r\0\x0B";

    /**
     * @return list<non-empty-string>
     */
    public static function parse(mixed $raw): array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return [];
        }

        if (is_array($raw)) {
            return self::normalizeList($raw);
        }

        $s = trim((string) $raw, self::TRIM_CHARS);
        if ($s === '') {
            return [];
        }

        if (str_starts_with($s, '[')) {
            $decoded = json_decode($s, true);
            if (is_array($decoded)) {
                return self::normalizeList($decoded);
            }
            if (str_contains($s, ',')) {
                throw new InvalidArgumentException('previous_keys looks like a JSON array but could not be decoded.');
            }
        }

        return self::normalizeList(explode(',', $s), true);
    }

    /**
     * @param array<int|string, mixed> $items
     * @return list<non-empty-string>
     */
    private static function normalizeList(array $items, bool $trim = false): array
    {
        $out = [];
        foreach ($items as $item) {
            if (! is_string($item) && ! is_int($item) && ! is_float($item)) {
                continue;
            }
            $k = (string) $item;
            if ($trim) {
                $k = trim($k, self::TRIM_CHARS);
            }
            // Skip blank/whitespace-only entries without stripping bytes from real raw keys.
            if (trim($k, self::TRIM_CHARS) === '') {
                continue;
            }
            $out[] = $k;
        }

        return $out;
    }
}
