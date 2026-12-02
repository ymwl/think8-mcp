<?php

declare(strict_types=1);

namespace ymwl\think8mcp\MCP;

use ymwl\think8mcp\MCP\Tools\ToolInterface;

/**
 * MCP Server 核心
 *
 * 通过 stdio 传输层实现 JSON-RPC 2.0 协议的 MCP Server。
 * 从 STDIN 逐行读取请求，将响应写入 STDOUT，调试信息写入 STDERR。
 */
class Server
{
    /** @var array<string, ToolInterface> 已注册的工具，键为工具名称 */
    private array $tools = [];

    /** @var bool 是否已完成初始化握手 */
    private bool $initialized = false;

    /** @var bool 是否启用调试日志（详细记录每个请求/响应） */
    private bool $debug;

    /** @var bool 是否已输出过 STDERR 标识，确保关键日志始终可见 */
    private bool $stderrEnabled;

    public function __construct(bool $debug = false)
    {
        $this->debug         = $debug;
        $this->stderrEnabled = true;
    }

    /**
     * 注册一个 MCP 工具
     */
    public function registerTool(ToolInterface $tool): self
    {
        $this->tools[$tool->getName()] = $tool;
        $this->log("已注册工具: {$tool->getName()}", false);
        return $this;
    }

    /**
     * 批量注册工具
     *
     * @param ToolInterface[] $tools
     */
    public function registerTools(array $tools): self
    {
        foreach ($tools as $tool) {
            $this->registerTool($tool);
        }
        return $this;
    }

    /**
     * 启动 MCP Server 主循环
     * 持续监听 STDIN，处理请求，直到输入流关闭。
     */
    public function run(): void
    {
        $this->log("Think8 MCP MCP Server 启动（协议版本: " . Protocol::PROTOCOL_VERSION . "）", false);
        $this->log("已注册工具: " . implode(', ', array_keys($this->tools)), false);
        $this->log("等待来自 STDIN 的请求...", false);

        // 设置为非缓冲输出，确保每条响应立即发送
        if (function_exists('stream_set_blocking')) {
            stream_set_blocking(STDIN, true);
        }

        while (true) {
            $line = fgets(STDIN);

            // STDIN 关闭（EOF），正常退出
            if ($line === false) {
                if (feof(STDIN)) {
                    $this->log("STDIN 已关闭，服务器退出。", false);
                    exit(0);
                }
                // 被信号中断（EINTR），继续等待
                continue;
            }

            $line = trim($line);

            // 跳过空行
            if ($line === '') {
                continue;
            }

            $this->log("收到请求: {$line}", false);

            // ob_start 防止工具内部的意外 echo/print 污染 JSON-RPC STDOUT 流
            ob_start();
            try {
                $response = $this->handleRequest($line);
                ob_end_clean();
            } catch (\Throwable $e) {
                ob_end_clean();
                $this->log("未捕获异常: {$e->getMessage()}");
                $decoded  = json_decode($line, true);
                $response = Protocol::buildErrorResponse(
                    $decoded['id'] ?? null,
                    Protocol::ERROR_INTERNAL_ERROR,
                    'Unexpected error: ' . $e->getMessage()
                );
            }

            if ($response !== null) {
                $this->sendResponse($response);
            }
        }
    }

    /**
     * 处理单条 JSON-RPC 请求，返回响应数组或 null（通知类消息不需要响应）
     */
    private function handleRequest(string $rawJson): ?array
    {
        // 解析 JSON
        try {
            $request = Protocol::decode($rawJson);
        } catch (\JsonException $e) {
            $this->log("JSON 解析错误: {$e->getMessage()}");
            return Protocol::buildErrorResponse(null, Protocol::ERROR_PARSE_ERROR, 'Parse error: ' . $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            $this->log("无效请求: {$e->getMessage()}");
            return Protocol::buildErrorResponse(null, Protocol::ERROR_INVALID_REQUEST, 'Invalid Request: ' . $e->getMessage());
        }

        $id     = $request['id'];
        $method = $request['method'];
        $params = $request['params'];
        $isNotification = (bool)$request['isNotification'];

        $this->log("处理方法: {$method}（id=" . json_encode($id) . "）", false);

        return match ($method) {
            Protocol::METHOD_INITIALIZE    => $this->handleInitialize($id, $params),
            Protocol::METHOD_INITIALIZED   => null, // 通知，不需要响应
            Protocol::METHOD_TOOLS_LIST    => $this->handleToolsList($id, $params),
            Protocol::METHOD_TOOLS_CALL    => $this->handleToolsCall($id, $params),
            Protocol::METHOD_PING          => Protocol::buildPongResponse($id),
            Protocol::METHOD_CANCEL        => null, // 取消通知，不需要响应
            Protocol::METHOD_LEGACY_CANCEL => null, // 兼容旧客户端的取消通知
            default                              => $isNotification
                ? null
                : Protocol::buildErrorResponse($id, Protocol::ERROR_METHOD_NOT_FOUND, "Method not found: {$method}"),
        };
    }

    /**
     * 处理 initialize 请求
     */
    private function handleInitialize(int|string|null $id, array $params): array
    {
        $clientName        = $params['clientInfo']['name'] ?? 'unknown';
        $clientVersion     = $params['clientInfo']['version'] ?? 'unknown';
        $protocolVersion   = $params['protocolVersion'] ?? '';
        $clientCapabilities = $params['capabilities'] ?? [];

        $this->log("收到 initialize 请求: 客户端={$clientName} v{$clientVersion}, 请求协议版本={$protocolVersion}", false);

        $response = Protocol::buildInitializeResponse($id, $protocolVersion);
        $this->initialized = true;

        $negotiated = $response['result']['protocolVersion'] ?? '?';
        $this->log("初始化握手完成，协商协议版本: {$negotiated}", false);

        return $response;
    }

    /**
     * 处理 tools/list 请求
     */
    private function handleToolsList(int|string|null $id, array $params): array
    {
        $toolList = [];

        foreach ($this->tools as $tool) {
            $toolList[] = [
                'name'        => $tool->getName(),
                'description' => $tool->getDescription(),
                'inputSchema' => $tool->getInputSchema(),
            ];
        }

        $this->log("返回 " . count($toolList) . " 个工具", false);

        return Protocol::buildToolsListResponse($id, $toolList);
    }

    /**
     * 处理 tools/call 请求
     */
    private function handleToolsCall(int|string|null $id, array $params): array
    {
        $toolName  = $params['name'] ?? null;
        $toolInput = $params['arguments'] ?? [];

        if (!is_string($toolName) || $toolName === '') {
            return Protocol::buildErrorResponse(
                $id,
                Protocol::ERROR_INVALID_PARAMS,
                'Missing required parameter: name'
            );
        }

        if (!isset($this->tools[$toolName])) {
            return Protocol::buildErrorResponse(
                $id,
                Protocol::ERROR_METHOD_NOT_FOUND,
                "Tool not found: {$toolName}"
            );
        }

        $tool  = $this->tools[$toolName];
        $input = is_array($toolInput) ? $toolInput : [];

        $this->log("执行工具: {$toolName}，参数: " . json_encode($input, JSON_UNESCAPED_UNICODE), false);

        // 先按工具自己声明的 schema 校验参数：缺必填、类型不符、越界的当场指回字段，
        // 用 isError 结果回给模型（而不是协议错误），让它改对参数再调一次
        $checked = InputValidator::check($input, $tool->getInputSchema());

        if ($checked['errors'] !== []) {
            $this->log("工具 {$toolName} 参数校验失败：" . implode('；', $checked['errors']));

            return Protocol::buildToolErrorResponse(
                $id,
                "参数不合规，工具未执行：\n- " . implode("\n- ", $checked['errors'])
                . "\n\n请按提示修正参数后重试。"
            );
        }

        try {
            $result = $tool->execute($checked['arguments']);
            $this->log("工具 {$toolName} 执行完成，结果长度: " . strlen($result), false);
            return Protocol::buildToolCallResponse($id, $result);
        } catch (\Throwable $e) {
            $this->log("工具 {$toolName} 执行异常: " . $e->getMessage());

            // 工具自身的失败（业务校验不过、磁盘/数据库/网络出错）按 MCP 规范回成
            // isError 结果而不是协议错误：客户端会将其当作可读的失败原因交给模型，
            // 模型才能据此换参数、换做法或直接告诉使用者原因
            return Protocol::buildToolErrorResponse(
                $id,
                "工具 {$toolName} 执行失败：{$e->getMessage()}\n"
                . "若属参数或环境问题，请修正后重试；若属配置限制（例如工具被开关禁用），重复调用不会生效。"
            );
        }
    }

    /**
     * 将响应编码为 JSON 并写入 STDOUT
     *
     * 若写入失败（SIGPIPE 被忽略后 fwrite 返回 false），说明客户端已断开，优雅退出。
     */
    private function sendResponse(array $response): void
    {
        try {
            $json = Protocol::encode($response);
            $this->log("发送响应: {$json}", false);
        } catch (\JsonException $e) {
            $this->log("响应序列化失败: {$e->getMessage()}");
            $json = '{"jsonrpc":"2.0","id":null,"error":{"code":-32603,"message":"Internal serialization error"}}';
        }

        // 写入 STDOUT，每条响应以换行符结尾
        $written = @fwrite(STDOUT, $json . "\n");
        if ($written === false) {
            $this->log("STDOUT 写入失败（客户端已断开），服务器退出。", false);
            exit(0);
        }
        @fflush(STDOUT);
    }

    /**
     * 向 STDERR 写入日志
     *
     * 关键事件（初始化、错误、EOF 等）始终输出，不受 --debug 控制。
     * 只有请求/响应体的详细内容受 --debug 控制，避免正常使用时日志过多。
     */
    private function log(string $message, bool $always = true): void
    {
        if (!$always && !$this->debug) {
            return;
        }

        if (!$this->stderrEnabled) {
            return;
        }

        $timestamp = date('Y-m-d H:i:s');
        @fwrite(STDERR, "[{$timestamp}] [think8-mcp] {$message}\n");
    }
}
