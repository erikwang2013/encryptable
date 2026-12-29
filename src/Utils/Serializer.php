<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace Erikwang2013\Encryptable\Utils;

use Erikwang2013\Encryptable\Exceptions\SerializationException;
use Erikwang2013\Encryptable\Exceptions\UnserializationException;

class Serializer
{
    const SUPPORTED_TYPES = [
        'string',
        'integer',
        'double',
        'boolean',
        'NULL',
    ];

    public static function serialize(mixed $value): string
    {
        $valueType = gettype($value);

        if (! in_array($valueType, self::SUPPORTED_TYPES, true)) {
            throw new SerializationException;
        }

        if ($valueType === 'NULL') {
            return 'NULL:';
        }

        if ($valueType === 'boolean') {
            return $value ? 'boolean:1' : 'boolean:0';
        }

        if ($valueType === 'double') {
            // var_export honours serialize_precision; pin -1 (shortest exact round-trip)
            // so apps that changed the ini still round-trip 0.1+0.2.
            $previous = ini_get('serialize_precision');
            if ($previous !== '-1') {
                ini_set('serialize_precision', '-1');
            }
            try {
                $formatted = var_export($value, true);
            } finally {
                if ($previous !== false && $previous !== '-1') {
                    ini_set('serialize_precision', $previous);
                }
            }

            return 'double:' . $formatted;
        }

        return "{$valueType}:" . strval($value);
    }

    public static function unserialize(string $payload): mixed
    {
        $payload = explode(':', $payload, 2);

        if (count($payload) !== 2) {
            throw new UnserializationException;
        }

        [$valueType, $value] = $payload;

        if ($valueType === 'NULL') {
            return null;
        }

        if (! in_array($valueType, self::SUPPORTED_TYPES, true)) {
            throw new UnserializationException;
        }

        // settype() maps the non-finite tokens produced by var_export() to 0.0.
        if ($valueType === 'double' && ($value === 'INF' || $value === '-INF' || $value === 'NAN')) {
            return $value === 'NAN' ? NAN : ($value === 'INF' ? INF : -INF);
        }

        if (! settype($value, $valueType)) {
            throw new UnserializationException;
        }

        return $value;
    }
}
