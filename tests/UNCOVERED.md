# UNCOVERED — 未覆盖模块及原因

以下 src 类**无法在当前开发环境完整实例化或调用**，未编写测试。其余 src 模块均有覆盖（运行 `vendor/bin/phpunit --coverage-text` 查看，需在 phpunit.xml 配置 `<source>`）。

| 类 | 硬依赖（未安装） | 可测性 |
|---|---|---|
| `src/Bridge/Hyperf/HyperfDbDriverDetector.php` | `hyperf/db-connection`（`Hyperf\DbConnection\Db` 静态调用） | 不可实例化后调用静态连接方法 |
| `src/Composer/Plugin.php` | `composer/composer`（`Composer\Plugin\PluginInterface` 等 API） | 不可实例化 |

新增的测试依赖（require-dev）：

- `topthink/framework` — `tests/BridgeThinkPhpTest.php` 用真实 ThinkPHP 8 `App` 验证 `ThinkphpEncryptable::register()`、插件配置注入、`ThinkEncryptableConfig` 与 `ThinkDbDriverDetector`。
- `hyperf/contract` — `tests/BridgePureTest.php` 用 `ConfigInterface` 桩验证 `HyperfEncryptableConfig`。
- `tests/BridgePureTest.php` 另以子进程模拟 `psr/container` v1.1 签名，验证 `ThinkPsrContainerAdapter` 兼容性。
- `tests/WebmanEncryptableTest.php` 用 Illuminate `Repository` 模拟 Webman 插件配置，验证 `WebmanEncryptable::register()`。

剩余未覆盖项补齐方式：

1. Hyperf：`HyperfDbDriverDetector` 需要 `hyperf/db-connection`（连同 `hyperf/database`）作为 require-dev，或重构为可注入的连接工厂后再测。
2. Composer：`Plugin::onPostPackageEvent()` 需要 `composer/composer` 作为 require-dev，用临时目录验证 `ensurePluginAppPhp` / `publishHyperfPluginAutoloadConfig` 的文件发布逻辑。
