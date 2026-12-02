<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use ymwl\think8mcp\MCP\InputValidator;

$schema = [
    'type'       => 'object',
    'properties' => [
        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
        'mode'  => ['type' => 'string', 'enum' => ['get', 'post']],
        'tags'  => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 2],
        'force' => ['type' => 'boolean'],
    ],
    'required' => ['limit'],
];

// ---- 通过的情况 -------------------------------------------------------

$checked = InputValidator::check(['limit' => 3], $schema);
assertSameValue([], $checked['errors'], 'integer passes');
assertSameValue(3, $checked['arguments']['limit'], 'integer stays integer');

$checked = InputValidator::check(['limit' => '5'], $schema);
assertSameValue([], $checked['errors'], 'numeric string is accepted for integer');
assertSameValue(5, $checked['arguments']['limit'], 'numeric string is coerced to integer');

$checked = InputValidator::check(['limit' => 5.0], $schema);
assertSameValue(5, $checked['arguments']['limit'], 'float without fraction is coerced to integer');

$checked = InputValidator::check(['limit' => 1, 'mode' => 'get'], $schema);
assertSameValue([], $checked['errors'], 'enum value passes');

$checked = InputValidator::check(['limit' => 1, 'tags' => ['a', 'b']], $schema);
assertSameValue([], $checked['errors'], 'array of strings passes');

$checked = InputValidator::check(['limit' => 1, 'force' => 1], $schema);
assertSameValue(true, $checked['arguments']['force'], '1 is coerced to boolean true');

$checked = InputValidator::check(['limit' => 1, 'force' => 'false'], $schema);
assertSameValue(false, $checked['arguments']['force'], 'string "false" is coerced to boolean false');

// 空数组在 array 与 object 两种声明下都放行（JSON 里 {} 与 [] 解成 PHP 后都是空数组）
$checked = InputValidator::check(['limit' => 1, 'tags' => []], $schema);
assertSameValue([], $checked['errors'], 'empty array passes for array type');

$checked = InputValidator::check(['limit' => 1, 'extra' => ['whatever' => true]], $schema);
assertSameValue([], $checked['errors'], 'undeclared property is ignored');

// 无参工具：properties 写成 (object)[]
$noArgs = InputValidator::check([], ['type' => 'object', 'properties' => (object)[], 'required' => []]);
assertSameValue([], $noArgs['errors'], 'tool without parameters passes');

// ---- 必填项 -----------------------------------------------------------

$checked = InputValidator::check([], $schema);
assertContains('缺少必填参数 limit', $checked['errors'][0] ?? '', 'missing required parameter is reported');

$checked = InputValidator::check(['limit' => null], $schema);
assertContains('缺少必填参数 limit', $checked['errors'][0] ?? '', 'null required parameter is reported as missing');

$checked = InputValidator::check(['limit' => []], $schema);
assertContains('缺少必填参数 limit', $checked['errors'][0] ?? '', 'empty array required parameter is reported as missing');

$checked = InputValidator::check(['limit' => 0], $schema);
assertSameValue('参数 limit 不能小于 1，实际是 0', $checked['errors'][0] ?? '', 'zero is a value, not a missing parameter');

// ---- 类型不符 ---------------------------------------------------------

$checked = InputValidator::check(['limit' => 'abc'], $schema);
assertTrue($checked['errors'] !== [], 'non numeric string fails for integer');
assertContains('应为整数', $checked['errors'][0] ?? '', 'integer type error mentions the expected type');

$checked = InputValidator::check(['limit' => 1, 'mode' => ['get']], $schema);
assertContains('应为字符串', $checked['errors'][0] ?? '', 'array fails for string');

$checked = InputValidator::check(['limit' => 1, 'force' => 'yes'], $schema);
assertContains('应为布尔值', $checked['errors'][0] ?? '', 'unknown string fails for boolean');

$checked = InputValidator::check(['limit' => 1, 'tags' => ['a' => 'x']], $schema);
assertContains('应为数组', $checked['errors'][0] ?? '', 'associative array fails for array type');

// ---- 取值越界 ---------------------------------------------------------

$checked = InputValidator::check(['limit' => 11], $schema);
assertContains('不能大于 10', $checked['errors'][0] ?? '', 'maximum is enforced');

$checked = InputValidator::check(['limit' => 1, 'mode' => 'delete'], $schema);
assertContains('get / post', $checked['errors'][0] ?? '', 'enum mismatch lists allowed values');

$checked = InputValidator::check(['limit' => 1, 'tags' => ['a', 'b', 'c']], $schema);
assertContains('最多 2 项', $checked['errors'][0] ?? '', 'maxItems is enforced');

// 数组元素里的类型错误要指到具体下标；可无损转换的（数字转字符串）不报错
$checked = InputValidator::check(['limit' => 1, 'tags' => ['a', 2]], $schema);
assertSameValue([], $checked['errors'], 'scalar item is coerced to string silently');
assertSameValue('2', $checked['arguments']['tags'][1], 'integer item becomes string');

$checked = InputValidator::check(['limit' => 1, 'tags' => ['a', ['b']]], $schema);
assertContains('tags[1]', $checked['errors'][0] ?? '', 'item type error points at the element index');

// ---- 错误条数上限 -----------------------------------------------------

$manyRequired = ['type' => 'object', 'properties' => [], 'required' => ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h']];
$checked      = InputValidator::check([], $manyRequired);
assertSameValue(7, count($checked['errors']), 'at most MAX_ERRORS errors plus one summary line');
assertContains('另有 2 处', $checked['errors'][6], 'overflow errors are summarized');

echo "InputValidator checks passed.\n";
