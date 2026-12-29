<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace Erikwang2013\Encryptable\Tests;

use Erikwang2013\Encryptable\Bridge\ThinkPHP\ThinkphpEncryptable;
use Erikwang2013\Encryptable\Contracts\DbDriverDetector;
use Erikwang2013\Encryptable\Encryption;
use Erikwang2013\Encryptable\PHPEncrypter;
use think\App;
use think\Container as ThinkContainer;
use think\facade\Config as ThinkConfig;

final class BridgeThinkPhpTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/encryptable-tp-'.uniqid();
        mkdir($this->root.'/config/plugin/erikwang2013/encryptable', 0777, true);
        $this->resetFacadeState();
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
        $this->resetFacadeState();
        parent::tearDown();
    }

    private function resetFacadeState(): void
    {
        Encryption::setFallbackConfig(null);
        Encryption::setContainer(null);
        Encryption::setResolver(null);
        ThinkContainer::setInstance(null);
        $this->resetContainers();
    }

    public function test_register_binds_singletons_and_roundtrips(): void
    {
        file_put_contents(
            $this->root.'/config/plugin/erikwang2013/encryptable/app.php',
            '<?php return ["key" => str_repeat("k", 16), "cipher" => "aes-128-ecb", "previous_keys" => []];'
        );

        $app = new App($this->root);
        ThinkphpEncryptable::register($app);

        self::assertSame(['key' => str_repeat('k', 16), 'cipher' => 'aes-128-ecb', 'previous_keys' => []], ThinkConfig::get('encryptable'));
        self::assertSame('tp-bridge', Encryption::php()->decrypt(Encryption::php()->encrypt('tp-bridge')));
        self::assertSame(
            $app->make(PHPEncrypter::class),
            $app->make(PHPEncrypter::class),
            'ThinkPHP bind() must keep a shared instance.'
        );
    }

    public function test_register_uses_legacy_encryptable_config_when_plugin_file_absent(): void
    {
        $app = new App($this->root);
        ThinkphpEncryptable::register($app);

        ThinkConfig::set(['key' => str_repeat('k', 16), 'cipher' => 'aes-128-ecb'], 'encryptable');

        self::assertSame('legacy', Encryption::php()->decrypt(Encryption::php()->encrypt('legacy')));
    }

    public function test_register_binds_think_db_driver_detector(): void
    {
        $app = new App($this->root);
        ThinkphpEncryptable::register($app);

        ThinkConfig::set([
            'default' => 'pg',
            'connections' => ['pg' => ['type' => 'pgsql']],
        ], 'database');

        self::assertTrue($app->make(DbDriverDetector::class)->isPostgres());
    }

    private function removeTree(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($path);
    }
}
