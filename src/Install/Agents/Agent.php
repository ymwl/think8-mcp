<?php

declare(strict_types=1);

namespace ymwl\think8mcp\Install\Agents;

/**
 * AI 编辑器代理抽象基类
 * 每个子类代表一种 AI 工具，知道如何检测自身是否安装、如何写 MCP 配置文件
 */
abstract class Agent
{
    /** 配置形态：直接写项目内的 MCP 配置文件 */
    public const CONFIG_FILE = 'file';

    /** 配置形态：客户端只提供图形界面，只能在界面里粘贴配置 */
    public const CONFIG_MANUAL = 'manual';

    /** 编辑器的唯一标识符（snake_case） */
    abstract public function name(): string;

    /** 在 UI 中显示的名称 */
    abstract public function displayName(): string;

    /** MCP 配置文件路径（相对于项目根目录）；手动型客户端可能没有固定文件，返回空串 */
    abstract public function mcpConfigPath(): string;

    /**
     * 配置形态：file = 可写项目内配置文件；manual = 只能界面里手动添加
     *
     * 国内客户端多以后者为主（设置面板里粘 JSON），路径不稳定，写文件反而会让
     * 用户以为配好了、实际没有程序读那个文件。
     */
    public function configType(): string
    {
        return self::CONFIG_FILE;
    }

    /**
     * 手动型的操作指引（多行文本，逐行输出给用户）
     */
    public function manualHint(): string
    {
        return '';
    }

    /**
     * 写入配置成功后的附加提示（例如 VS Code 还需要安装扩展）
     */
    public function postInstallHint(): string
    {
        return '';
    }

    /**
     * 检测该编辑器是否安装在当前系统（通过命令行检测）
     */
    public function detectOnSystem(): bool
    {
        $command = $this->systemCommand();
        if ($command === null) {
            return false;
        }

        // 子类可在命令里自带重定向；没有时按平台补上，避免 Windows 下
        // 误写 "2>/dev/null"（cmd 不认，会当文件名处理）
        if (stripos($command, '2>') === false) {
            $command .= PHP_OS_FAMILY === 'Windows' ? ' 2>nul' : ' 2>/dev/null';
        }

        $result = @shell_exec($command);
        return is_string($result) && trim($result) !== '';
    }

    /**
     * 检测当前项目中是否已有该编辑器的配置
     */
    public function detectInProject(string $rootPath): bool
    {
        foreach ($this->projectIndicators() as $indicator) {
            if (file_exists($rootPath . DIRECTORY_SEPARATOR . $indicator)
                || is_dir($rootPath . DIRECTORY_SEPARATOR . $indicator)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 写入 MCP 配置（JSON），如果文件已存在则合并 server 列表，不覆盖已有配置
     *
     * 手动型客户端没有可写的配置文件，直接返回 false（由调用方改为打印指引）。
     */
    public function writeMcpConfig(string $rootPath): bool
    {
        if ($this->configType() !== self::CONFIG_FILE || $this->mcpConfigPath() === '') {
            return false;
        }

        $configPath = rtrim($rootPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $this->mcpConfigPath();
        $dir        = dirname($configPath);

        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            return false;
        }

        $existing = [];
        if (file_exists($configPath)) {
            $decoded = json_decode(file_get_contents($configPath), true);
            if (is_array($decoded)) {
                $existing = $decoded;
            }
        }

        $serverKey = 'think8-mcp';
        $container = $this->containerKey();

        // 如果已存在此 server 配置则跳过
        if (isset($existing[$container][$serverKey])) {
            return true;
        }

        $existing[$container][$serverKey] = $this->serverConfig($rootPath);

        $json = json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";

        return file_put_contents($configPath, $json) !== false;
    }

    /**
     * 配置文件中存放 server 列表的键名
     *
     * 多数客户端用 mcpServers；VS Code（GitHub Copilot）用 servers。
     */
    protected function containerKey(): string
    {
        return 'mcpServers';
    }

    /**
     * 单条 server 配置（写文件与"界面里粘贴"共用同一份）
     *
     * @return array<string, mixed>
     */
    public function serverConfig(string $rootPath): array
    {
        return $this->mcpServerConfig($rootPath);
    }

    /**
     * 构建 MCP server 配置块
     *
     * @return array<string, mixed>
     */
    protected function mcpServerConfig(string $rootPath): array
    {
        $root = rtrim($rootPath, DIRECTORY_SEPARATOR);

        return [
            'command' => PHP_BINARY,
            'args'    => [$root . DIRECTORY_SEPARATOR . 'think', 'mcp:serve'],
            'cwd'     => $root,
        ];
    }

    /**
     * 用于系统级检测的 shell 命令（返回 null 表示不支持命令检测）
     */
    protected function systemCommand(): ?string
    {
        return null;
    }

    /**
     * 项目目录中可以判断该编辑器存在的文件/目录列表
     *
     * @return string[]
     */
    protected function projectIndicators(): array
    {
        return [];
    }
}
