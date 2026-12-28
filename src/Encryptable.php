<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace Erikwang2013\Encryptable;

use Erikwang2013\Encryptable\Exceptions\DecryptException;
use Erikwang2013\Encryptable\Exceptions\UnserializationException;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

class Encryptable implements CastsAttributes
{
    public function get($model, string $key, mixed $value, array $attributes): mixed
    {
        return Encryption::php()->decrypt($value);
    }

    public function set($model, string $key, mixed $value, array $attributes): ?string
    {
        $encrypter = Encryption::php();
        $candidates = [];

        $current = $attributes[$key] ?? null;
        if (is_string($current)) {
            $candidates[] = $current;
        }

        if (is_object($model) && method_exists($model, 'getRawOriginal')) {
            $original = $model->getRawOriginal($key);
            if (is_string($original)) {
                $candidates[] = $original;
            }
        }

        // Reuse an existing ciphertext for an unchanged value so random-IV ciphers
        // do not dirty the model or re-encrypt on every save.
        foreach ($candidates as $existing) {
            if (! Encryption::isEncrypted($existing)) {
                continue;
            }

            try {
                if ($encrypter->decrypt($existing) === $value) {
                    return $existing;
                }
            } catch (DecryptException|UnserializationException) {
                continue;
            }
        }

        return $encrypter->encrypt($value);
    }
}
