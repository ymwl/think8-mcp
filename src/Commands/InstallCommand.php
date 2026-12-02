<?php

declare(strict_types=1);

namespace ymwl\think8mcp\Commands;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use ymwl\think8mcp\Install\Agents\Agent;
use ymwl\think8mcp\Install\AgentsDetector;

class InstallCommand extends Command
{
    /** 选择列表里的“跳过”项，不走 Agent 配置 */
    private const SKIP_LABEL = '跳过（手动配置）';

    protected function configure(): void
    {
        $this->setName('mcp:install')
            ->setDescription('Install and configure Think8 MCP MCP Server');
    }

    protected function execute(Input $input, Output $output): int
    {
        $output->writeln('');
        $output->writeln('<info>╔══════════════════════════════════════╗</info>');
        $output->writeln('<info>║      Think8 MCP 安装向导         ║</info>');
        $output->writeln('<info>╚══════════════════════════════════════╝</info>');
        $output->writeln('');

        // ── 1. 选择启用哪些工具 ──────────────────────────────────────
        $output->writeln('<comment>请选择要启用的 MCP 工具：</comment>');
        $output->writeln('');

        $tools = [
            'app_info'           => $output->confirm($input, '  启用应用信息工具          (get_app_info)?', true),
            'routes'             => $output->confirm($input, '  启用路由列表工具          (get_routes)?', true),
            'schema'             => $output->confirm($input, '  启用数据库结构工具        (get_database_schema)?', true),
            'db_connections'     => $output->confirm($input, '  启用数据库连接检查工具    (database_connections)?', true),
            'commands'           => $output->confirm($input, '  启用命令执行工具          (run_think_command)?', true),
            'logs'               => $output->confirm($input, '  启用日志查看工具          (get_logs)?', true),
            'last_error'         => $output->confirm($input, '  启用最近错误工具          (get_last_error)?', true),
            'config'             => $output->confirm($input, '  启用配置读取工具          (get_config)?', true),
            'execute_sql'        => $output->confirm($input, '  启用 SQL 查询工具         (execute_sql)?', true),
            'run_php'            => $output->confirm($input, '  启用 PHP 执行工具         (run_php)?', true),
            'format_code'        => $output->confirm($input, '  启用代码格式化工具        (format_code)?', true),
            'get_absolute_url'   => $output->confirm($input, '  启用 URL 解析工具         (get_absolute_url)?', true),
        ];

        // 后加的 6 个工具不再逐个问，合并成一次确认；要单独关某个工具改 config/mcp.php 即可
        $enhanced = $output->confirm($input, '  启用增强工具（日志摘要 / HTTP 探测 / URL 解释 / 插件检查 / 单表备份 / 模板检查）?', true);

        $tools['log_summary']      = $enhanced;
        $tools['probe_http']       = $enhanced;
        $tools['explain_url']      = $enhanced;
        $tools['inspect_addon']    = $enhanced;
        $tools['db_backup']        = $enhanced;
        $tools['inspect_template'] = $enhanced;

        $output->writeln('');

        // ── 2. 选择 AI 工具 ──────────────────────────────────────────
        // 菜单由 AgentsDetector 生成：install 与 update 共用同一份客户端清单，
        // 新增一家只加一个子类，两边不会再不同步。
        $detector = new AgentsDetector();
        $choices  = array_map(fn(Agent $agent): string => $agent->displayName(), $detector->all());
        $choices[] = self::SKIP_LABEL;

        $aiTool = $output->choice(
            $input,
            '你使用哪个 AI 工具？',
            $choices,
            'Claude Code'
        );

        $output->writeln('');

        // ── 3. 发布配置文件 ──────────────────────────────────────────
        $this->publishConfig($tools, $output);

        // ── 4. 生成 MCP 配置文件 ─────────────────────────────────────
        if ($aiTool !== self::SKIP_LABEL) {
            $agent = $detector->findByDisplayName($aiTool);
            if ($agent !== null) {
                $this->applyAgentConfig($agent, $output);
            }
        }

        // ── 5. 完成提示 ───────────────────────────────────────────────
        $output->writeln('');
        $output->writeln('<info>✓ 安装完成！</info>');
        $output->writeln('');
        $output->writeln('下一步：');
        $output->writeln('  1. 重启你的 AI 工具以加载 MCP 配置');
        $output->writeln('  2. 在 AI 工具中验证连接：运行 <comment>get_app_info</comment> 工具');
        $output->writeln('');
        $output->writeln('如需调试，启动时加上 <comment>--debug</comment> 参数：');
        $output->writeln('  <comment>php think mcp:serve --debug</comment>');
        $output->writeln('');

        return 0;
    }

    /**
     * @param array<string, bool> $tools
     */
    private function publishConfig(array $tools, Output $output): void
    {
        $configPath = $this->app->getConfigPath() . 'mcp.php';

        if (file_exists($configPath)) {
            $output->writeln("  <comment>⚠ 配置文件已存在，跳过：{$configPath}</comment>");
            return;
        }

        $bool        = fn(bool $v): string => $v ? 'true' : 'false';
        $toolsLines  = '';
        $toolLabels  = [
            'app_info'         => 'app_info',
            'routes'           => 'routes',
            'schema'           => 'schema',
            'db_connections'   => 'db_connections',
            'commands'         => 'commands',
            'logs'             => 'logs',
            'last_error'       => 'last_error',
            'config'           => 'config',
            'execute_sql'      => 'execute_sql',
            'run_php'          => 'run_php',
            'format_code'      => 'format_code',
            'get_absolute_url' => 'get_absolute_url',
            'log_summary'      => 'log_summary',
            'probe_http'       => 'probe_http',
            'explain_url'      => 'explain_url',
            'inspect_addon'    => 'inspect_addon',
            'db_backup'        => 'db_backup',
            'inspect_template' => 'inspect_template',
        ];

        foreach ($toolLabels as $key => $_) {
            $val         = $bool($tools[$key] ?? true);
            $toolsLines .= "        '{$key}' => {$val},\n";
        }

        $content = <<<PHP
        <?php

        /**
         * Think8 MCP 配置文件（由 php think mcp:install 生成）
         *
         * 包内自带一份同名配置，项目目录里的这份优先。
         */

        return [
            'tools' => [
        {$toolsLines}    ],

            // 宿主自定义 MCP 工具类（须实现 ToolInterface）。装了 AI 快搭助手后
            // 通常改成 \app\mcp\McpToolRegistry::custom()，由它合并插件申报的工具
            'custom_tools' => [],

            // 站内 AI 助手专用只读工具；MCP Server 不读这个键，不会重复注册。
            // 装了 AI 快搭助手后改成 \app\mcp\McpToolRegistry::inSite()
            'in_site_tools' => [],

            // probe_http：allowed_hosts 追加允许探测的 host（回环与本机域名始终放行）
            'probe' => [
                'allowed_hosts' => [],
                'timeout'       => 5,
                'max_body'      => 3000,
            ],

            'logs' => [
                'path'      => runtime_path('log'),
                'max_lines' => 500,
            ],

            'commands' => [
                'forbidden' => ['serve', 'clear', 'optimize', 'build', 'mcp:serve'],
            ],

            // execute_sql 能读全库、run_php 能执行任意代码：两项跟随 .env 的 APP_DEV，
            // 线上 APP_DEV=0 时即使有人误启动 mcp:serve 也会在执行前被拒。
            'security' => [
                'allow_execute_sql' => function_exists('is_dev_mode') ? is_dev_mode() : false,
                'allow_run_php'     => function_exists('is_dev_mode') ? is_dev_mode() : false,
            ],
        ];
        PHP;

        if (file_put_contents($configPath, $content) !== false) {
            $output->writeln("  <info>✓ 配置文件已生成：{$configPath}</info>");
        } else {
            $output->writeln("  <error>✗ 配置文件生成失败，请检查目录权限：{$configPath}</error>");
        }
    }

    /**
     * 按客户端类型落配置：能写文件的直接写，只能界面添加的打印指引与 JSON
     */
    private function applyAgentConfig(Agent $agent, Output $output): void
    {
        $rootPath = $this->app->getRootPath();

        if ($agent->configType() === Agent::CONFIG_MANUAL) {
            $output->writeln("  <comment>⚠ {$agent->displayName()} 需要在客户端界面里手动添加：</comment>");
            foreach (explode("\n", $agent->manualHint()) as $line) {
                $output->writeln('  ' . $line);
            }
            $output->writeln('');
            $this->dumpSnippet($agent, $rootPath, $output);
            return;
        }

        if ($agent->writeMcpConfig($rootPath)) {
            $output->writeln("  <info>✓ MCP 配置已写入：{$agent->mcpConfigPath()}</info>");
            if ($agent->postInstallHint() !== '') {
                $output->writeln('  <comment>' . $agent->postInstallHint() . '</comment>');
            }
            return;
        }

        $output->writeln("  <error>✗ 写入失败：{$agent->mcpConfigPath()}</error>");
        $this->dumpSnippet($agent, $rootPath, $output);
    }

    /**
     * 把可粘贴的 JSON 落到项目根 mcp-config.json，并打印出来
     *
     * 界面型客户端（Trae、通义灵码）与写文件失败时都用它：用户复制即用，
     * 不必自己拼 command / args。
     */
    private function dumpSnippet(Agent $agent, string $rootPath, Output $output): void
    {
        $root = rtrim($rootPath, DIRECTORY_SEPARATOR);
        $json = json_encode(
            ['mcpServers' => ['think8-mcp' => $agent->serverConfig($root)]],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . "\n";

        $snippetFile = $root . DIRECTORY_SEPARATOR . 'mcp-config.json';

        $output->writeln('  把下面的 JSON 粘到客户端的 MCP 设置里：');
        $output->writeln('');
        foreach (explode("\n", rtrim($json)) as $line) {
            $output->writeln('    ' . $line);
        }
        $output->writeln('');

        if (file_put_contents($snippetFile, $json) !== false) {
            $output->writeln("  <info>✓ 同一份内容已存到：{$snippetFile}</info>");
        } else {
            $output->writeln("  <comment>⚠ 无法写入 {$snippetFile}，请直接复制上面的 JSON</comment>");
        }
    }
}
