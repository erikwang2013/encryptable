<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace Erikwang2013\Encryptable\Tests;

use Erikwang2013\Encryptable\Bridge\Webman\WebmanEncryptable;
use Erikwang2013\Encryptable\Encryption;
use Erikwang2013\Encryptable\PHPEncrypter;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;

final class WebmanEncryptableTest extends TestCase
{
    private Container $app;

    private Repository $config;

    protected function setUp(): void
    {
        $this->app = new Container;
        Container::setInstance($this->app);
        Facade::setFacadeApplication($this->app);

        $this->config = new Repository([
            'plugin' => [
                'erikwang2013' => [
                    'encryptable' => [
                        'app' => [
                            'key' => str_repeat('k', 16),
                            'cipher' => 'aes-128-ecb',
                            'previous_keys' => [],
                        ],
                    ],
                ],
            ],
            'database' => [
                'default' => 'mysql',
                'connections' => [
                    'mysql' => ['driver' => 'mysql'],
                    'pg' => ['driver' => 'pgsql'],
                ],
            ],
        ]);
        $this->app->instance('config', $this->config);

        Encryption::setFallbackConfig(null);
        Encryption::setContainer(null);
        Encryption::setResolver(null);
    }

    protected function tearDown(): void
    {
        Encryption::setFallbackConfig(null);
        Encryption::setContainer(null);
        Encryption::setResolver(null);
        $this->resetContainers();
        parent::tearDown();
    }

    public function test_register_reads_plugin_config_and_roundtrips(): void
    {
        WebmanEncryptable::register();

        self::assertSame('webman', Encryption::php()->decrypt(Encryption::php()->encrypt('webman')));
        self::assertSame('aes-128-ecb', Encryption::php()->cipher());
    }

    public function test_register_uses_previous_keys_from_plugin_config(): void
    {
        $old = str_repeat('o', 16);
        $payload = (new PHPEncrypter(new KeyRingTestConfig($old, [])))->encrypt('rotated', true);

        $this->config->set('plugin.erikwang2013.encryptable.app.previous_keys', [$old]);
        WebmanEncryptable::register();

        self::assertSame('rotated', Encryption::php()->decrypt($payload));
    }

    public function test_register_uses_mysql_fragment_for_mysql_connection(): void
    {
        WebmanEncryptable::register();

        self::assertStringContainsString('AES_DECRYPT(', Encryption::db()->decrypt('phone'));
    }

    public function test_register_uses_postgres_fragment_when_default_connection_is_postgres(): void
    {
        $this->config->set('database.default', 'pg');
        WebmanEncryptable::register();

        $sql = Encryption::db()->decrypt('phone');
        self::assertStringContainsString('decrypt(', $sql);
        self::assertStringNotContainsString('AES_DECRYPT(', $sql);
    }
}
