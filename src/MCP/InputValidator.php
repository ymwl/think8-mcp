<?php

declare(strict_types=1);

namespace ymwl\think8mcp\MCP;

/**
 * 工具入参校验器
 *
 * 在真正执行工具之前，按工具自己声明的 inputSchema 检查调用方传进来的参数，
 * 把"参数填错"这类问题当场指回具体字段，供模型自行改正后重试。
 *
 * 校验范围（只做下面这些，多的一概不管）：
 * - required：必填项缺失（键不存在、值为 null、必填数组为空）
 * - type：string / integer / number / boolean / array / object
 * - enum：取值必须在枚举内
 * - minimum / maximum：数值上下界
 * - minLength / maxLength：字符串长度
 * - minItems / maxItems：数组条数
 * - items.type：数组元素类型（只下钻一层，不再进对象内部）
 *
 * 刻意宽松：能在不丢信息的前提下转换就直接转换后交给工具，不报错——
 * 数字字符串转整数（"5" → 5）、整数转字符串（1 → "1"）、0/1 与 "true"/"false" 转布尔。
 * 转不了的才判错。
 */
class InputValidator
{
    /** 单次最多回报的错误条数，避免一次刷屏把模型带偏 */
    private const MAX_ERRORS = 6;

    /**
     * 校验参数，并把可转换的取值就地转换
     *
     * @param array $arguments 调用方传入的参数
     * @param array $schema    工具声明的 inputSchema
     * @return array{arguments: array, errors: string[]} arguments 为规范化后的参数，errors 为空表示通过
     */
    public static function check(array $arguments, array $schema): array
    {
        $errors = [];

        $properties = $schema['properties'] ?? [];
        if ($properties instanceof \stdClass) {
            $properties = (array)$properties; // 无参工具常写成 (object)[]
        }
        if (!is_array($properties)) {
            $properties = [];
        }

        $required = $schema['required'] ?? [];
        if (is_array($required)) {
            foreach ($required as $name) {
                if (!is_string($name) || $name === '') {
                    continue;
                }
                $missing = !array_key_exists($name, $arguments)
                    || $arguments[$name] === null
                    || $arguments[$name] === [];
                if ($missing) {
                    $errors[] = "缺少必填参数 {$name}";
                }
            }
        }

        foreach ($arguments as $name => $value) {
            if ($value === null || !isset($properties[$name]) || !is_array($properties[$name])) {
                continue; // 未在 schema 里声明的参数不管，交给工具自己
            }
            $arguments[$name] = self::normalize((string)$name, $value, $properties[$name], $errors);
        }

        if (count($errors) > self::MAX_ERRORS) {
            $more     = count($errors) - self::MAX_ERRORS;
            $errors   = array_slice($errors, 0, self::MAX_ERRORS);
            $errors[] = "另有 {$more} 处参数问题未逐条列出";
        }

        return ['arguments' => $arguments, 'errors' => $errors];
    }

    /**
     * 按单个字段的 schema 校验并规范化取值
     *
     * @param  string   $path   报错用的字段路径（如 limit、files[0].path）
     * @param  mixed    $value  原始取值
     * @param  array    $spec   字段 schema
     * @param  string[] $errors 错误收集器
     * @return mixed 规范化后的取值（校验失败时原样返回）
     */
    private static function normalize(string $path, mixed $value, array $spec, array &$errors): mixed
    {
        $type = $spec['type'] ?? null;

        if (is_string($type) && !self::applyType($path, $value, $type, $errors)) {
            return $value;
        }

        if (isset($spec['enum']) && is_array($spec['enum']) && $spec['enum'] !== []) {
            $matched = false;
            foreach ($spec['enum'] as $allowed) {
                if ($allowed === $value
                    || (is_scalar($value) && is_scalar($allowed) && (string)$allowed === (string)$value)
                ) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                $allowedText = implode(' / ', array_map(
                    static fn($item): string => is_scalar($item) ? (string)$item : gettype($item),
                    $spec['enum']
                ));
                $errors[] = "参数 {$path} 取值必须是 {$allowedText} 之一，实际传了 " . self::preview($value);
            }
        }

        if (is_int($value) || is_float($value)) {
            if (isset($spec['minimum']) && is_numeric($spec['minimum']) && $value < $spec['minimum']) {
                $errors[] = "参数 {$path} 不能小于 {$spec['minimum']}，实际是 {$value}";
            }
            if (isset($spec['maximum']) && is_numeric($spec['maximum']) && $value > $spec['maximum']) {
                $errors[] = "参数 {$path} 不能大于 {$spec['maximum']}，实际是 {$value}";
            }
        }

        if (is_string($value)) {
            $length = mb_strlen($value);
            if (isset($spec['minLength']) && is_int($spec['minLength']) && $length < $spec['minLength']) {
                $errors[] = "参数 {$path} 长度不能小于 {$spec['minLength']} 个字符";
            }
            if (isset($spec['maxLength']) && is_int($spec['maxLength']) && $length > $spec['maxLength']) {
                $errors[] = "参数 {$path} 长度不能大于 {$spec['maxLength']} 个字符";
            }
        }

        if (is_array($value)) {
            $count = count($value);
            if (isset($spec['minItems']) && is_int($spec['minItems']) && $count < $spec['minItems']) {
                $errors[] = "参数 {$path} 至少需要 {$spec['minItems']} 项，实际 {$count} 项";
            }
            if (isset($spec['maxItems']) && is_int($spec['maxItems']) && $count > $spec['maxItems']) {
                $errors[] = "参数 {$path} 最多 {$spec['maxItems']} 项，实际 {$count} 项";
            }
            if (isset($spec['items']) && is_array($spec['items'])) {
                foreach ($value as $index => $item) {
                    $value[$index] = self::normalize($path . '[' . $index . ']', $item, $spec['items'], $errors);
                }
            }
        }

        return $value;
    }

    /**
     * 按声明的类型校验并就地转换取值
     *
     * @return bool 通过返回 true；类型不符返回 false（并写入一条错误）
     */
    private static function applyType(string $path, mixed &$value, string $type, array &$errors): bool
    {
        switch ($type) {
            case 'string':
                if (is_string($value)) {
                    return true;
                }
                if (is_int($value) || is_float($value)) {
                    $value = (string)$value;
                    return true;
                }
                break;

            case 'integer':
                if (is_int($value)) {
                    return true;
                }
                if (is_string($value) && preg_match('/^[+-]?\d+$/', trim($value)) === 1) {
                    $value = (int)trim($value);
                    return true;
                }
                if (is_float($value) && (float)(int)$value === $value) {
                    $value = (int)$value;
                    return true;
                }
                break;

            case 'number':
                if (is_int($value) || is_float($value)) {
                    return true;
                }
                if (is_string($value) && is_numeric(trim($value))) {
                    $value = trim($value) + 0;
                    return true;
                }
                break;

            case 'boolean':
                if (is_bool($value)) {
                    return true;
                }
                if ($value === 0 || $value === 1) {
                    $value = (bool)$value;
                    return true;
                }
                if (is_string($value)) {
                    $lower = strtolower(trim($value));
                    if ($lower === 'true' || $lower === 'false') {
                        $value = $lower === 'true';
                        return true;
                    }
                }
                break;

            case 'array':
                // JSON 解成 PHP 后，列表与关联数组的差别就是"键是否为 0..n-1"；
                // 空数组两种类型都认，否则 {} 与 [] 会被判成同一种错。
                if (is_array($value) && ($value === [] || self::isList($value))) {
                    return true;
                }
                break;

            case 'object':
                if (is_array($value) && ($value === [] || !self::isList($value))) {
                    return true;
                }
                break;
        }

        $errors[] = "参数 {$path} 应为" . self::typeName($type)
            . "，实际是" . self::typeName(self::valueType($value))
            . '：' . self::preview($value);

        return false;
    }

    /**
     * 判断数组是否为"列表"（键从 0 连续递增）
     *
     * 不用 array_is_list()：它要求 PHP 8.1，本包最低支持 8.0。
     */
    private static function isList(array $value): bool
    {
        $expected = 0;
        foreach ($value as $key => $_) {
            if ($key !== $expected) {
                return false;
            }
            $expected++;
        }
        return true;
    }

    /**
     * 取值的类型名（用于报错）
     */
    private static function valueType(mixed $value): string
    {
        if (is_int($value)) {
            return 'integer';
        }
        if (is_float($value)) {
            return 'number';
        }
        if (is_bool($value)) {
            return 'boolean';
        }
        if (is_string($value)) {
            return 'string';
        }
        if (is_array($value)) {
            return self::isList($value) ? 'array' : 'object';
        }
        if ($value === null) {
            return 'null';
        }
        return gettype($value);
    }

    /**
     * 类型名转中文（报错正文用中文，模型按中文描述改参数不会跑偏）
     */
    private static function typeName(string $type): string
    {
        $map = [
            'string'  => '字符串',
            'integer' => '整数',
            'number'  => '数字',
            'boolean' => '布尔值（true/false）',
            'array'   => '数组',
            'object'  => '对象',
            'null'    => '空值',
        ];

        return $map[$type] ?? $type;
    }

    /**
     * 取值预览（截断，避免把大段内容塞进报错里）
     */
    private static function preview(mixed $value): string
    {
        $text = is_scalar($value)
            ? (is_bool($value) ? ($value ? 'true' : 'false') : (string)$value)
            : (string)json_encode($value, JSON_UNESCAPED_UNICODE);

        if (mb_strlen($text) > 40) {
            $text = mb_substr($text, 0, 40) . '…';
        }

        return $text;
    }
}
