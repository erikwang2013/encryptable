<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace Erikwang2013\Encryptable;

use Illuminate\Support\ServiceProvider;
use Erikwang2013\Encryptable\Bridge\Laravel\IlluminateDbDriverDetector;
use Erikwang2013\Encryptable\Bridge\Laravel\IlluminateEncryptableConfig;
use Erikwang2013\Encryptable\Contracts\DbDriverDetector;
use Erikwang2013\Encryptable\Contracts\EncryptableConfigContract;
use Erikwang2013\Encryptable\Rules\ExistsEncrypted;
use Erikwang2013\Encryptable\Rules\UniqueEncrypted;
use Erikwang2013\Encryptable\Support\PackagePluginPaths;

class EncryptableServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            $this->resolveIlluminateStyleEncryptableConfigPath(),
            'encryptable'
        );

        $this->app->singleton(EncryptableConfigContract::class, function () {
            return new IlluminateEncryptableConfig;
        });

        $this->app->singleton(DbDriverDetector::class, function () {
            return new IlluminateDbDriverDetector;
        });

        $this->app->singleton(PHPEncrypter::class, function ($app) {
            return new PHPEncrypter(
                $app->make(EncryptableConfigContract::class)
            );
        });

        $this->app->singleton(DBEncrypter::class, function ($app) {
            return new DBEncrypter(
                $app->make(EncryptableConfigContract::class),
                $app->make(DbDriverDetector::class)
            );
        });
    }

    public function boot(): void
    {
        [$vendor, $package] = PackagePluginPaths::splitVendorPackage();

        $this->publishes([
            dirname(__DIR__).'/config/encryptable.php' => config_path('encryptable.php'),
            dirname(__DIR__).'/config/stubs/plugin-app.php' => config_path("plugin/{$vendor}/{$package}/app.php"),
        ], 'encryptable-config');

        if (class_exists(\Illuminate\Validation\Rule::class)) {
            \Illuminate\Validation\Rule::macro(
                'uniqueEncrypted',
                fn (string $table, string $column = 'NULL') => new UniqueEncrypted($table, $column)
            );

            \Illuminate\Validation\Rule::macro(
                'existsEncrypted',
                fn (string $table, string $column = 'NULL') => new ExistsEncrypted($table, $column)
            );
        }
    }

    private function resolveIlluminateStyleEncryptableConfigPath(): string
    {
        [$vendor, $package] = PackagePluginPaths::splitVendorPackage();
        $plugin = config_path("plugin/{$vendor}/{$package}/app.php");
        if (is_file($plugin)) {
            return $plugin;
        }

        $legacy = config_path('encryptable.php');
        if (is_file($legacy)) {
            return $legacy;
        }

        return dirname(__DIR__).'/config/encryptable.php';
    }
}
