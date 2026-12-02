<?php

declare(strict_types=1);

namespace ymwl\think8mcp\Install;

use ymwl\think8mcp\Install\Agents\Agent;
use ymwl\think8mcp\Install\Agents\ClaudeCode;
use ymwl\think8mcp\Install\Agents\CodeBuddy;
use ymwl\think8mcp\Install\Agents\Codex;
use ymwl\think8mcp\Install\Agents\Cursor;
use ymwl\think8mcp\Install\Agents\GeminiCli;
use ymwl\think8mcp\Install\Agents\GitHubCopilot;
use ymwl\think8mcp\Install\Agents\Lingma;
use ymwl\think8mcp\Install\Agents\Qoder;
use ymwl\think8mcp\Install\Agents\Trae;
use ymwl\think8mcp\Install\Agents\Windsurf;

class AgentsDetector
{
    /** @var Agent[] 所有支持的 Agent（顺序即安装向导里的菜单顺序） */
    private array $agents;

    public function __construct()
    {
        $this->agents = [
            new ClaudeCode(),
            new Cursor(),
            // 国内客户端：Qoder 可写项目级配置，其余两家走界面粘贴
            new Qoder(),
            new Trae(),
            new Lingma(),
            // 腾讯 CodeBuddy 官方落点不统一，先按项目级文件写，向导会提示退路
            new CodeBuddy(),
            // 海外客户端
            new Windsurf(),
            new GitHubCopilot(),
            new GeminiCli(),
            new Codex(),
        ];
    }

    /**
     * 返回所有支持的 Agent 实例
     *
     * @return Agent[]
     */
    public function all(): array
    {
        return $this->agents;
    }

    /**
     * 通过系统命令检测当前系统安装了哪些编辑器
     *
     * @return Agent[]
     */
    public function detectOnSystem(): array
    {
        return array_values(array_filter(
            $this->agents,
            fn(Agent $agent): bool => $agent->detectOnSystem()
        ));
    }

    /**
     * 通过项目文件特征检测当前项目使用了哪些编辑器
     *
     * @return Agent[]
     */
    public function detectInProject(string $rootPath): array
    {
        return array_values(array_filter(
            $this->agents,
            fn(Agent $agent): bool => $agent->detectInProject($rootPath)
        ));
    }

    /**
     * 通过名称获取 Agent
     */
    public function findByName(string $name): ?Agent
    {
        foreach ($this->agents as $agent) {
            if ($agent->name() === $name) {
                return $agent;
            }
        }
        return null;
    }

    /**
     * 可写项目级配置文件的客户端（手动型不在其中）
     *
     * @return Agent[]
     */
    public function writable(): array
    {
        return array_values(array_filter(
            $this->agents,
            fn(Agent $agent): bool => $agent->configType() === Agent::CONFIG_FILE
        ));
    }

    /**
     * 通过 displayName 获取 Agent
     */
    public function findByDisplayName(string $displayName): ?Agent
    {
        foreach ($this->agents as $agent) {
            if ($agent->displayName() === $displayName) {
                return $agent;
            }
        }
        return null;
    }
}
