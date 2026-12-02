<?php

declare(strict_types=1);

namespace ymwl\think8mcp\Commands;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use ymwl\think8mcp\Install\Agents\Agent;
use ymwl\think8mcp\Install\AgentsDetector;

/**
 * 同步更新 MCP 客户端配置
 *
 * 功能：
 *   1. 检测项目中哪些编辑器已配置 MCP
 *   2. 重新写入最新的 MCP 配置（不覆盖已有 server 条目）
 */
class UpdateCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('mcp:update')
            ->setDescription('更新各 AI 编辑器的 MCP 配置');
    }

    protected function execute(Input $input, Output $output): int
    {
        $output->writeln('');
        $output->writeln('<info>╔══════════════════════════════════════╗</info>');
        $output->writeln('<info>║    Think8 MCP · 更新              ║</info>');
        $output->writeln('<info>╚══════════════════════════════════════╝</info>');
        $output->writeln('');

        $rootPath = $this->app->getRootPath();
        $this->updateMcpConfigs($rootPath, $output);

        $output->writeln('<info>✓ 更新完成！</info>');
        $output->writeln('');

        return 0;
    }

    private function updateMcpConfigs(string $rootPath, Output $output): void
    {
        $output->writeln('<comment>── MCP 配置更新 ──────────────────────────</comment>');

        $detector = new AgentsDetector();

        // 优先检测项目中已有的编辑器配置
        $detected = $detector->detectInProject($rootPath);

        if (empty($detected)) {
            // 没有项目级配置时，尝试系统级检测
            $detected = $detector->detectOnSystem();
        }

        if (empty($detected)) {
            $output->writeln('  <comment>未检测到任何 AI 编辑器，跳过 MCP 配置更新。</comment>');
            $output->writeln('  <comment>如需手动配置，请运行：php think mcp:install</comment>');
            $output->writeln('');
            return;
        }

        foreach ($detected as $agent) {
            // 界面型客户端没有配置文件可写，写也会失败，直接告知用户去何处配置
            if ($agent->configType() === Agent::CONFIG_MANUAL) {
                $output->writeln("  <comment>•</comment> {$agent->displayName()}：需在客户端界面手动添加，本命令不处理");
                continue;
            }

            $configFile   = rtrim($rootPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $agent->mcpConfigPath();
            $alreadyExist = file_exists($configFile);

            $ok = $agent->writeMcpConfig($rootPath);

            if ($ok) {
                $action = $alreadyExist ? '已检查' : '已生成';
                $output->writeln("  <info>✓</info> {$agent->displayName()}：{$action} {$agent->mcpConfigPath()}");
            } else {
                $output->writeln("  <error>✗</error> {$agent->displayName()}：写入失败 {$agent->mcpConfigPath()}");
            }
        }

        $output->writeln('');
    }
}
