<?php

declare(strict_types=1);

/**
 * 测试引导文件
 *
 * 本仓库不引入 PHPUnit 等测试依赖（包本身零额外运行时依赖，测试同样保持零依赖）：
 * 直接 require 被测源文件，用下面的几个断言函数跑原生 PHP。
 *
 * 运行方式：
 *   php tests/run-all.php          # 全部用例
 *   php tests/InputValidatorTest.php  # 单个文件
 */

require_once __DIR__ . '/../src/MCP/Protocol.php';
require_once __DIR__ . '/../src/MCP/InputValidator.php';
require_once __DIR__ . '/../src/MCP/Tools/ToolInterface.php';
require_once __DIR__ . '/../src/MCP/Server.php';

// 其余类按 psr-4 约定自动加载：新增客户端子类时不必回来补 require
spl_autoload_register(function (string $class): void {
    $prefix = 'ymwl\\think8mcp\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

if (!function_exists('assertSameValue')) {
    /**
     * 全等断言（类型与值都必须一致）
     */
    function assertSameValue(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            fwrite(STDERR, "Assertion failed: {$message}\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true) . "\n");
            exit(1);
        }
    }
}

if (!function_exists('assertTrue')) {
    /**
     * 真值断言
     */
    function assertTrue(bool $actual, string $message): void
    {
        if ($actual !== true) {
            fwrite(STDERR, "Assertion failed: {$message}\nExpected: true\nActual: false\n");
            exit(1);
        }
    }
}

if (!function_exists('assertContains')) {
    /**
     * 子串断言
     */
    function assertContains(string $needle, string $haystack, string $message): void
    {
        if (strpos($haystack, $needle) === false) {
            fwrite(STDERR, "Assertion failed: {$message}\nNeedle: {$needle}\nHaystack: {$haystack}\n");
            exit(1);
        }
    }
}
