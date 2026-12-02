<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use ymwl\think8mcp\MCP\Protocol;

foreach (Protocol::SUPPORTED_PROTOCOL_VERSIONS as $version) {
    $response = Protocol::buildInitializeResponse(1, $version);
    assertSameValue($version, $response['result']['protocolVersion'], "initialize negotiates {$version}");
}

$fallback = Protocol::buildInitializeResponse(1, '2099-01-01');
assertSameValue(Protocol::PROTOCOL_VERSION, $fallback['result']['protocolVersion'], 'unknown protocol falls back to latest supported version');

// 服务端只声明 tools：不向客户端下发项目规范 / 提示词 / 技能文档
$declared = Protocol::buildInitializeResponse(1, Protocol::PROTOCOL_VERSION);
assertSameValue(['tools'], array_keys($declared['result']['capabilities']), 'initialize only advertises tools');
assertSameValue(false, isset($declared['result']['instructions']), 'initialize carries no project instructions');

$request = Protocol::decode('{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25"}}');
assertSameValue(false, $request['isNotification'], 'initialize request is not a notification');
assertSameValue(1, $request['id'], 'initialize request id is preserved');

$initialized = Protocol::decode('{"jsonrpc":"2.0","method":"notifications/initialized"}');
assertSameValue(true, $initialized['isNotification'], 'initialized message is a notification');
assertSameValue(null, $initialized['id'], 'notification id is null when omitted');

$cancelled = Protocol::decode('{"jsonrpc":"2.0","method":"notifications/cancelled","params":{"requestId":1,"reason":"test"}}');
assertSameValue(Protocol::METHOD_CANCEL, $cancelled['method'], 'new cancellation notification is recognized');
assertSameValue(true, $cancelled['isNotification'], 'new cancellation is a notification');

$legacyCancel = Protocol::decode('{"jsonrpc":"2.0","method":"$/cancelRequest","params":{"id":1}}');
assertSameValue(Protocol::METHOD_LEGACY_CANCEL, $legacyCancel['method'], 'legacy cancellation notification is preserved');
assertSameValue(true, $legacyCancel['isNotification'], 'legacy cancellation is a notification');

// 响应编码：中文不转义、非法 UTF-8 不抛异常（工具输出可能含 BLOB 列、图片响应体）
$encoded = Protocol::encode(['text' => '中文', 'blob' => "bad\xB1\x31utf8"]);
assertContains('中文', $encoded, 'encode keeps Chinese unescaped');
assertTrue(json_decode($encoded, true) !== null, 'encode still produces valid JSON for invalid UTF-8 input');

// 工具执行失败用 result.isError 表达；协议错误用 error.code 表达，两者不混用
$toolError = Protocol::buildToolErrorResponse(7, '参数不合规');
assertSameValue(true, $toolError['result']['isError'], 'tool error sets isError in result');
assertSameValue(false, array_key_exists('error', $toolError), 'tool error does not use the JSON-RPC error field');
assertSameValue(7, $toolError['id'], 'tool error keeps request id');
assertSameValue('参数不合规', $toolError['result']['content'][0]['text'], 'tool error keeps the message text');

$protocolError = Protocol::buildErrorResponse(8, Protocol::ERROR_INVALID_PARAMS, 'bad params');
assertSameValue(Protocol::ERROR_INVALID_PARAMS, $protocolError['error']['code'], 'protocol error keeps json-rpc error code');

// 工具成功响应不应带 isError，否则客户端会把它当失败
$toolOk = Protocol::buildToolCallResponse(9, 'ok');
assertSameValue(false, array_key_exists('isError', $toolOk['result']), 'successful tool result has no isError flag');

// 握手自报版本必须与包的发布标签一致（1.0.6 起由用例锁住，避免忘改版本号）
assertSameValue('1.2.0', Protocol::SERVER_VERSION, 'server version is bumped together with the release tag');

echo "Protocol compatibility checks passed.\n";
