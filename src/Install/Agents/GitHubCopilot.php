<?php

declare(strict_types=1);

namespace ymwl\think8mcp\Install\Agents;

/**
 * GitHub Copilot（VS Code）
 *
 * 与其它客户端两点不同：
 *   1. 工作区配置里 server 列表的键是 servers，不是 mcpServers；
 *   2. 每个条目要声明 type: stdio，且不需要 cwd（think 脚本用绝对路径）。
 */
class GitHubCopilot extends Agent
{
    public function name(): string
    {
        return 'github_copilot';
    }

    public function displayName(): string
    {
        return 'GitHub Copilot (VS Code)';
    }

    public function mcpConfigPath(): string
    {
        return '.vscode/mcp.json';
    }

    public function postInstallHint(): string
    {
        return '提示：VS Code 需安装 GitHub Copilot 扩展，并在工作区信任后启用 MCP。';
    }

    protected function containerKey(): string
    {
        return 'servers';
    }

    /**
     * @return array<string, mixed>
     */
    protected function mcpServerConfig(string $rootPath): array
    {
        $root = rtrim($rootPath, DIRECTORY_SEPARATOR);

        return [
            'type'    => 'stdio',
            'command' => PHP_BINARY,
            'args'    => [$root . DIRECTORY_SEPARATOR . 'think', 'mcp:serve'],
        ];
    }

    protected function systemCommand(): ?string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'where code' : 'command -v code';
    }

    protected function projectIndicators(): array
    {
        return ['.vscode'];
    }
}
