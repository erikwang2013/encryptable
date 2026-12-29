<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace Erikwang2013\Encryptable\Tests;

use Erikwang2013\Encryptable\Bridge\Hyperf\ConfigProvider;
use Erikwang2013\Encryptable\Bridge\Hyperf\HyperfDbDriverDetector;
use Erikwang2013\Encryptable\Bridge\Hyperf\HyperfEncryptableConfig;
use Erikwang2013\Encryptable\Bridge\ThinkPHP\ThinkPsrContainerAdapter;
use Erikwang2013\Encryptable\Contracts\DbDriverDetector;
use Erikwang2013\Encryptable\Contracts\EncryptableConfigContract;
use Erikwang2013\Encryptable\DBEncrypter;
use Erikwang2013\Encryptable\PHPEncrypter;
use Hyperf\Contract\ConfigInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests for bridge classes that don't need a running framework.
 * Framework-dependent glue (Hyperf DB detector, Composer plugin) is listed in tests/UNCOVERED.md.
 */
final class BridgePureTest extends TestCase
{
    public function test_hyperf_config_provider_maps_dependencies(): void
    {
        $dependencies = (new ConfigProvider)()['dependencies'];

        self::assertSame(HyperfEncryptableConfig::class, $dependencies[EncryptableConfigContract::class]);
        self::assertSame(HyperfDbDriverDetector::class, $dependencies[DbDriverDetector::class]);
        self::assertSame(PHPEncrypter::class, $dependencies[PHPEncrypter::class]);
        self::assertSame(DBEncrypter::class, $dependencies[DBEncrypter::class]);
    }

    public function test_hyperf_config_reads_plugin_prefix_then_legacy_fallback(): void
    {
        $config = $this->hyperfConfig([
            'plugins.erikwang2013.encryptable.key' => 'plugin-key',
            'plugins.erikwang2013.encryptable.cipher' => 'aes-256-ecb',
            'plugins.erikwang2013.encryptable.previous_keys' => 'old-1,old-2',
            'encryptable.key' => 'legacy-key',
        ]);
        $wrapper = new HyperfEncryptableConfig($config);

        self::assertSame('plugin-key', $wrapper->getKey());
        self::assertSame('aes-256-ecb', $wrapper->getCipher());
        self::assertSame(['old-1', 'old-2'], $wrapper->getPreviousKeys());

        $legacy = new HyperfEncryptableConfig($this->hyperfConfig(['encryptable.key' => 'legacy-key']));
        self::assertSame('legacy-key', $legacy->getKey());
        self::assertSame('aes-256-gcm', $legacy->getCipher());
        self::assertSame([], $legacy->getPreviousKeys());
    }

    public function test_hyperf_config_returns_null_key_and_cipher_when_empty(): void
    {
        $wrapper = new HyperfEncryptableConfig($this->hyperfConfig([
            'plugins.erikwang2013.encryptable.key' => '',
            'plugins.erikwang2013.encryptable.cipher' => '',
        ]));

        self::assertNull($wrapper->getKey());
        self::assertNull($wrapper->getCipher());
    }

    /**
     * ThinkPsrContainerAdapter must load under psr/container 1.1 (untyped params);
     * psr/container 2.x (installed here) adds parameter types, so test in a subprocess.
     */
    public function test_think_psr_adapter_is_compatible_with_psr_container_v1_signatures(): void
    {
        if (! function_exists('proc_open')) {
            self::markTestSkipped('proc_open is not available.');
        }

        $adapter = realpath(__DIR__.'/../src/Bridge/ThinkPHP/ThinkPsrContainerAdapter.php');
        $code = <<<PHP
namespace Psr\\Container {
    interface ContainerInterface {
        public function get(\$id);
        public function has(\$id);
    }
}
namespace {
    require %s;
    \$think = new class {
        public function make(\$id) { return 'made:' . \$id; }
        public function bound(\$id) { return \$id === 'bound-id'; }
    };
    \$adapter = new \\Erikwang2013\\Encryptable\\Bridge\\ThinkPHP\\ThinkPsrContainerAdapter(\$think);
    echo \$adapter->get('x'), '|', (\$adapter->has('bound-id') ? 'y' : 'n'), '|', (\$adapter->has('no') ? 'y' : 'n');
}
PHP;
        $code = sprintf($code, var_export($adapter, true));

        $process = proc_open(
            [PHP_BINARY, '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        self::assertSame('', $stderr);
        self::assertSame(0, $exit);
        self::assertSame('made:x|y|n', $stdout);
    }

    public function test_think_psr_adapter_get_delegates_to_make(): void
    {
        $think = new class {
            public function make(string $id): string
            {
                return 'made:' . $id;
            }
        };

        self::assertSame('made:service', (new ThinkPsrContainerAdapter($think))->get('service'));
    }

    public function test_think_psr_adapter_has_via_bound(): void
    {
        $think = new class {
            public function bound(string $id): bool
            {
                return $id === 'bound-id';
            }
        };

        $adapter = new ThinkPsrContainerAdapter($think);

        self::assertTrue($adapter->has('bound-id'));
        self::assertFalse($adapter->has('other'));
    }

    public function test_think_psr_adapter_has_via_psr_container(): void
    {
        $think = new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                return $id;
            }

            public function has(string $id): bool
            {
                return $id === 'psr-id';
            }
        };

        $adapter = new ThinkPsrContainerAdapter($think);

        self::assertTrue($adapter->has('psr-id'));
        self::assertFalse($adapter->has('nope'));
    }

    public function test_think_psr_adapter_has_false_without_capabilities(): void
    {
        self::assertFalse((new ThinkPsrContainerAdapter(new \stdClass))->has('anything'));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function hyperfConfig(array $values): ConfigInterface
    {
        return new class ($values) implements ConfigInterface {
            /**
             * @param  array<string, mixed>  $values
             */
            public function __construct(private array $values)
            {
            }

            public function get(string $key, mixed $default = null): mixed
            {
                return $this->values[$key] ?? $default;
            }

            public function has(string $keys): bool
            {
                return array_key_exists($keys, $this->values);
            }

            public function set(string $key, mixed $value): void
            {
                $this->values[$key] = $value;
            }
        };
    }
}
