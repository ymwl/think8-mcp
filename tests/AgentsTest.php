<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use ymwl\think8mcp\Install\Agents\Agent;
use ymwl\think8mcp\Install\AgentsDetector;

$detector = new AgentsDetector();

// ── 客户端清单 ──────────────────────────────────────────────
foreach (
    [
        'claude_code',
        'cursor',
        'qoder',
        'trae',
        'lingma',
        'codebuddy',
        'windsurf',
        'github_copilot',
        'gemini_cli',
        'codex',
    ] as $name
) {
    assertTrue($detector->findByName($name) !== null, "agent {$name} is registered");
}

$displayNames = array_map(fn(Agent $agent): string => $agent->displayName(), $detector->all());
assertSameValue(
    count($displayNames),
    count(array_unique($displayNames)),
    'display names are unique (menu items cannot collide)'
);

// 手动型客户端不参与写文件，writable() 里不应出现
foreach ($detector->all() as $agent) {
    if ($agent->configType() === Agent::CONFIG_MANUAL) {
        assertSameValue('', $agent->mcpConfigPath(), "manual agent {$agent->name()} has no config path");
        assertTrue($agent->manualHint() !== '', "manual agent {$agent->name()} explains how to add manually");
    }
}

$writableNames = array_map(fn(Agent $agent): string => $agent->name(), $detector->writable());
assertTrue(!in_array('trae', $writableNames, true), 'trae is not writable');
assertTrue(!in_array('lingma', $writableNames, true), 'lingma is not writable');
assertTrue(in_array('qoder', $writableNames, true), 'qoder is writable');

// ── 文件写入 ────────────────────────────────────────────────
$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'think8mcp-agents-' . getmypid() . '-' . mt_rand(1000, 9999);
mkdir($root, 0777, true);
$rootWithSep = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

// Qoder：项目级 .qoder/mcp.json，command 指向 php，args 指向本项目的 think 脚本
$qoder = $detector->findByName('qoder');
assertTrue($qoder->writeMcpConfig($rootWithSep), 'qoder config is written');

$qoderFile = $root . '/.qoder/mcp.json';
assertTrue(is_file($qoderFile), 'qoder writes .qoder/mcp.json');

$qoderData = json_decode((string) file_get_contents($qoderFile), true);
assertSameValue('think8-mcp', array_key_first($qoderData['mcpServers']), 'qoder keeps the think8-mcp server key');
assertContains('think', implode(' ', $qoderData['mcpServers']['think8-mcp']['args']), 'qoder args point at the think script');

// 幂等：重复写不报错、不产生重复条目
assertTrue($qoder->writeMcpConfig($rootWithSep), 'qoder config rewrite is idempotent');
$qoderAgain = json_decode((string) file_get_contents($qoderFile), true);
assertSameValue(1, count($qoderAgain['mcpServers']), 'qoder config holds exactly one server after rewrite');

// 合并：已有的其它 server 必须保留
mkdir($root . '/.cursor', 0777, true);
file_put_contents($root . '/.cursor/mcp.json', '{"mcpServers":{"other":{"command":"x"}}}');
$cursor = $detector->findByName('cursor');
assertTrue($cursor->writeMcpConfig($rootWithSep), 'cursor config is written');

$cursorData = json_decode((string) file_get_contents($root . '/.cursor/mcp.json'), true);
assertTrue(isset($cursorData['mcpServers']['other']), 'cursor merge keeps existing servers');
assertTrue(isset($cursorData['mcpServers']['think8-mcp']), 'cursor merge appends think8-mcp');

// 手动型：拒绝写文件，且磁盘上不产生目录
$trae = $detector->findByName('trae');
assertSameValue(Agent::CONFIG_MANUAL, $trae->configType(), 'trae is a manual client');
assertSameValue(false, $trae->writeMcpConfig($rootWithSep), 'manual client refuses to write config');
assertSameValue(false, is_dir($root . '/.trae'), 'manual client creates no config directory');

$lingma = $detector->findByName('lingma');
assertContains('STDIO', $lingma->manualHint(), 'lingma hint tells the user to pick STDIO');

// VS Code：容器键是 servers，且条目要声明 type=stdio
$copilot = $detector->findByName('github_copilot');
assertTrue($copilot->writeMcpConfig($rootWithSep), 'github copilot config is written');

$vsData = json_decode((string) file_get_contents($root . '/.vscode/mcp.json'), true);
assertTrue(isset($vsData['servers']['think8-mcp']), 'vs code uses the servers container');
assertSameValue('stdio', $vsData['servers']['think8-mcp']['type'], 'vs code declares stdio transport');
assertSameValue(false, isset($vsData['mcpServers']), 'vs code does not use the mcpServers key');

// ── 清理 ────────────────────────────────────────────────────
$remove = function (string $dir) use (&$remove): void {
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        is_dir($path) ? $remove($path) : unlink($path);
    }
    rmdir($dir);
};
$remove($root);

echo "Agent install checks passed.\n";
