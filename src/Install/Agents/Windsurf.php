<?php

declare(strict_types=1);

namespace ymwl\think8mcp\Install\Agents;

class Windsurf extends Agent
{
    public function name(): string
    {
        return 'windsurf';
    }

    public function displayName(): string
    {
        return 'Windsurf';
    }

    public function mcpConfigPath(): string
    {
        return '.windsurf/mcp_config.json';
    }

    protected function systemCommand(): ?string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'where windsurf' : 'command -v windsurf';
    }

    protected function projectIndicators(): array
    {
        return ['.windsurf', '.windsurf/mcp_config.json'];
    }
}
