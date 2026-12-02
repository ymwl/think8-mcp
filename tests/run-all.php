<?php

declare(strict_types=1);

/**
 * 测试总入口：php tests/run-all.php
 *
 * 任一用例失败都会立刻以退出码 1 结束（断言函数里 exit(1)），
 * 便于在提交前或发版前一条命令自查。
 */

$tests = [
    'ProtocolCompatibilityTest.php' => '协议握手、编解码、错误报文形态',
    'InputValidatorTest.php'        => '入参校验与类型规范化',
    'ToolCallTest.php'              => 'tools/call 的成功 / isError / 协议错误的边界',
    'AgentsTest.php'                => '客户端清单、项目级配置写入、界面型客户端的处理',
];

foreach ($tests as $file => $description) {
    echo "── {$description}（tests/{$file}）\n";
    require __DIR__ . '/' . $file;
}

echo "\nAll tests passed.\n";
