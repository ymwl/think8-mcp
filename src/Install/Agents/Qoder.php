<?php

declare(strict_types=1);

namespace ymwl\think8mcp\Install\Agents;

/**
 * Qoder（阿里）
 *
 * 项目级配置写在 .qoder/mcp.json，已被宿主根目录 init-qoder-mcp.ps1 实测跑通；
 * 用户级配置另在 ~/.qoder/settings.json 的 mcpServers 字段（IDE 内「我的服务」）。
 */
class Qoder extends Agent
{
    public function name(): string
    {
        return 'qoder';
    }

    public function displayName(): string
    {
        return 'Qoder（阿里）';
    }

    public function mcpConfigPath(): string
    {
        return '.qoder/mcp.json';
    }

    protected function systemCommand(): ?string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'where qoder' : 'command -v qoder';
    }

    protected function projectIndicators(): array
    {
        return ['.qoder', '.qoder/mcp.json'];
    }
}
