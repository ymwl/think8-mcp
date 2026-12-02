<?php

declare(strict_types=1);

namespace ymwl\think8mcp\Install\Agents;

/**
 * CodeBuddy（腾讯）
 *
 * 官方出现过三种落点（.codebuddy/mcp_settings.json、项目根 .mcp.json、
 * 用户级 ~/.codebuddy.json），这里按项目级 .codebuddy/mcp_settings.json 写入，
 * 并在安装提示里给出「面板里没出现就改用粘贴」的退路。
 */
class CodeBuddy extends Agent
{
    public function name(): string
    {
        return 'codebuddy';
    }

    public function displayName(): string
    {
        return 'CodeBuddy（腾讯）';
    }

    public function mcpConfigPath(): string
    {
        return '.codebuddy/mcp_settings.json';
    }

    protected function systemCommand(): ?string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'where codebuddy' : 'command -v codebuddy';
    }

    protected function projectIndicators(): array
    {
        return ['.codebuddy', '.codebuddy/mcp_settings.json'];
    }
}
