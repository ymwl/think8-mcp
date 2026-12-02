<?php

declare(strict_types=1);

namespace ymwl\think8mcp\Install\Agents;

/**
 * Gemini CLI（Google）
 *
 * 沿用命令原有落点 .gemini/mcp.json，尚未逐版本实测；如果该版本改用别的路径，
 * 安装向导打印的 JSON 可以直接粘进客户端的配置里。
 */
class GeminiCli extends Agent
{
    public function name(): string
    {
        return 'gemini_cli';
    }

    public function displayName(): string
    {
        return 'Gemini CLI';
    }

    public function mcpConfigPath(): string
    {
        return '.gemini/mcp.json';
    }

    public function postInstallHint(): string
    {
        return '提示：Gemini CLI 需已安装并登录才能读到这份配置。';
    }

    protected function systemCommand(): ?string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'where gemini' : 'command -v gemini';
    }

    protected function projectIndicators(): array
    {
        return ['.gemini'];
    }
}
