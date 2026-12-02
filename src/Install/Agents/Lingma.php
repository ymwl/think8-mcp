<?php

declare(strict_types=1);

namespace ymwl\think8mcp\Install\Agents;

/**
 * 通义灵码 / Qoder CN（阿里，VS Code 与 JetBrains 插件）
 *
 * 配置入口在插件内的「MCP 工具」页，没有插件级配置文件可写，按手动型处理：
 * 类型固定选 STDIO，再把命令与参数分别填进表单。
 */
class Lingma extends Agent
{
    public function name(): string
    {
        return 'lingma';
    }

    public function displayName(): string
    {
        return '通义灵码 / Qoder CN';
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
        return "打开插件的「MCP 工具」页 → 添加，类型选 STDIO：\n"
            . '  命令 = 下面 JSON 里的 command 值（php.exe 的绝对路径）' . "\n"
            . '  参数 = 依次填 think、mcp:serve 两项（不要写在一行里）' . "\n"
            . '官方文档：help.aliyun.com/zh/lingma/guide-for-using-mcp';
    }
}
