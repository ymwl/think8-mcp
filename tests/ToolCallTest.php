<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use ymwl\think8mcp\MCP\Server;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

/**
 * 测试用工具：记录调用次数与入参，可切换到抛异常模式
 */
final class FakeTool implements ToolInterface
{
    public int $calls = 0;

    /** @var array<string, mixed> */
    public array $lastArgs = [];

    public function __construct(private bool $failInExecute = false) {}

    public function getName(): string
    {
        return 'fake_tool';
    }

    public function getDescription(): string
    {
        return '测试用工具';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'limit' => ['type' => 'integer', 'minimum' => 1],
                'mode'  => ['type' => 'string', 'enum' => ['a', 'b']],
            ],
            'required' => ['limit'],
        ];
    }

    public function execute(array $params): string
    {
        $this->calls++;
        $this->lastArgs = $params;

        if ($this->failInExecute) {
            throw new \RuntimeException('磁盘写入失败');
        }

        return 'ok:' . json_encode($params, JSON_UNESCAPED_UNICODE);
    }
}

/**
 * 走 Server::handleRequest()，把响应当作"客户端实际收到的报文"
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function callServer(Server $server, string $method, array $params, int $id = 1): array
{
    $handler = new \ReflectionMethod(Server::class, 'handleRequest');
    $handler->setAccessible(true);

    $response = $handler->invoke($server, json_encode([
        'jsonrpc' => '2.0',
        'id'      => $id,
        'method'  => $method,
        'params'  => $params,
    ], JSON_UNESCAPED_UNICODE));

    assertTrue(is_array($response), "server returns a response for {$method}");

    return $response;
}

// ---- 正常调用：不带 isError，参数按 schema 规范化后交给工具 -----------

$tool   = new FakeTool();
$server = (new Server(false))->registerTool($tool);

$response = callServer($server, 'tools/call', ['name' => 'fake_tool', 'arguments' => ['limit' => '5']]);
assertSameValue(false, array_key_exists('isError', $response['result']), 'successful call has no isError');
assertSameValue('ok:{"limit":5}', $response['result']['content'][0]['text'], 'tool receives coerced integer argument');
assertSameValue(1, $tool->calls, 'tool executed once');

// ---- 缺必填参数：回 isError，且工具不执行 -----------------------------

$tool   = new FakeTool();
$server = (new Server(false))->registerTool($tool);

$response = callServer($server, 'tools/call', ['name' => 'fake_tool', 'arguments' => []]);
assertSameValue(true, $response['result']['isError'], 'missing required parameter returns isError');
assertContains('缺少必填参数 limit', $response['result']['content'][0]['text'], 'validation message names the field');
assertSameValue(false, array_key_exists('error', $response), 'validation failure does not use json-rpc error');
assertSameValue(0, $tool->calls, 'tool is not executed when validation fails');

// ---- 类型不符：回 isError，提示里带期望类型 ---------------------------

$tool   = new FakeTool();
$server = (new Server(false))->registerTool($tool);

$response = callServer($server, 'tools/call', ['name' => 'fake_tool', 'arguments' => ['limit' => 'abc']]);
assertSameValue(true, $response['result']['isError'], 'type mismatch returns isError');
assertContains('应为整数', $response['result']['content'][0]['text'], 'type error explains the expected type');

// ---- 枚举越界：回 isError，列出可选值 ---------------------------------

$tool   = new FakeTool();
$server = (new Server(false))->registerTool($tool);

$response = callServer($server, 'tools/call', ['name' => 'fake_tool', 'arguments' => ['limit' => 1, 'mode' => 'c']]);
assertSameValue(true, $response['result']['isError'], 'enum mismatch returns isError');
assertContains('a / b', $response['result']['content'][0]['text'], 'enum error lists allowed values');

// ---- 工具内部抛异常：回 isError，异常原因可读 -------------------------

$tool   = new FakeTool(true);
$server = (new Server(false))->registerTool($tool);

$response = callServer($server, 'tools/call', ['name' => 'fake_tool', 'arguments' => ['limit' => 1]]);
assertSameValue(true, $response['result']['isError'], 'tool exception returns isError instead of json-rpc error');
assertContains('磁盘写入失败', $response['result']['content'][0]['text'], 'exception message is passed through');
assertSameValue(false, array_key_exists('error', $response), 'tool exception does not use json-rpc error field');

// ---- 请求本身不合法：仍走协议层错误 -----------------------------------

$server = (new Server(false))->registerTool(new FakeTool());

$response = callServer($server, 'tools/call', ['name' => 'not_exists', 'arguments' => []]);
assertSameValue(-32601, $response['error']['code'], 'unknown tool stays a protocol error');

$response = callServer($server, 'tools/call', ['arguments' => []]);
assertSameValue(-32602, $response['error']['code'], 'missing tool name stays a protocol error');

echo "Tool call error handling checks passed.\n";
