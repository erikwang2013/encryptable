<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace Erikwang2013\Encryptable\Bridge\Webman;

use Erikwang2013\Encryptable\Config\EnvDbDriverDetector;
use Erikwang2013\Encryptable\DBEncrypter;
use Erikwang2013\Encryptable\Encrypter;
use Erikwang2013\Encryptable\Encryption;
use Erikwang2013\Encryptable\PHPEncrypter;
use RuntimeException;

/**
 * Registers the package for Webman (no Laravel Application / service providers):
 * reads {@code config('plugin.erikwang2013.encryptable.app.*')} and installs a resolver.
 *
 * Call {@see self::register()} once during bootstrap.
 */
final class WebmanEncryptable
{
    public static function register(): void
    {
        $config = new WebmanPluginEncryptableConfig;
        $php = new PHPEncrypter($config);
        $db = new DBEncrypter($config, new EnvDbDriverDetector(self::databaseDriver()));

        Encryption::setResolver(static function (string $abstract) use ($php, $db): Encrypter {
            if ($abstract === PHPEncrypter::class) {
                return $php;
            }
            if ($abstract === DBEncrypter::class) {
                return $db;
            }

            throw new RuntimeException("Unable to resolve [{$abstract}].");
        });
    }

    /**
     * Webman + illuminate/database keeps the Laravel-style database config under {@code database.*}.
     */
    private static function databaseDriver(): ?string
    {
        if (! function_exists('config')) {
            return null;
        }

        $connection = config('database.default');
        if (! is_string($connection) || $connection === '') {
            return null;
        }

        $driver = config("database.connections.{$connection}.driver");

        return is_string($driver) && $driver !== '' ? $driver : null;
    }
}
