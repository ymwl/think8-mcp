<?php

declare(strict_types=1);

namespace ymwl\think8mcp\Install\Agents;

/**
 * Trae（字节）
 *
 * 官方入口是「设置 → MCP → 添加 → 填 JSON」，没有稳定的项目级配置文件，
 * 因此按手动型处理：安装向导打印可粘贴的 JSON，不往磁盘上猜路径写文件。
 */
class Trae extends Agent
{
    public function name(): string
    {
        return 'trae';
    }

    public function displayName(): string
    {
        return 'Trae（字节）';
    }

    public function mcpConfigPath(): string
    {
        return '';
    }

    public function configType(): string
    {
        return self::CONFIG_MANUAL;
    }

    public function manualHint(): string
    {
        return "打开 Trae：设置 → MCP → 添加 → 选「手动配置」，把下面的 JSON 整段粘进去。\n"
            . '官方文档：docs.trae.ai/ide/add-mcp-servers';
    }

    protected function systemCommand(): ?string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'where trae' : 'command -v trae';
    }

    protected function projectIndicators(): array
    {
        return ['.trae'];
    }
}
