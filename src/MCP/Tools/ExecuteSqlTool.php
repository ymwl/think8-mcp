<?php

declare(strict_types=1);

namespace ymwl\think8mcp\MCP\Tools;

use think\App;

/**
 * SQL 执行工具 - 在 ThinkPHP 数据库连接上执行只读 SQL 查询
 */
class ExecuteSqlTool implements ToolInterface
{
    /** 允许执行的只读 SQL 指令（含 CTE 和标准 SQL：WITH/VALUES/TABLE） */
    private const ALLOWED_COMMANDS = ['SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN', 'WITH', 'VALUES', 'TABLE'];

    /** 最多返回的行数 */
    private const MAX_ROWS = 100;

    /** 格式化表格时每列最大宽度 */
    private const MAX_COL_WIDTH = 40;

    public function __construct(
        private App $app
    ) {}

    public function getName(): string
    {
        return 'execute_sql';
    }

    public function getDescription(): string
    {
        return '在 ThinkPHP 数据库连接上执行 SQL 查询，只允许只读查询（SELECT/SHOW/DESCRIBE/EXPLAIN/WITH CTE/VALUES/TABLE）。结果以紧凑 TSV（制表符分隔）返回，最多 100 行、单元格最多 40 字符，需自行用 LIMIT 控制行数。';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'sql' => [
                    'type'        => 'string',
                    'description' => '要执行的 SQL 语句，只支持 SELECT、SHOW、DESCRIBE、DESC、EXPLAIN、WITH（CTE）、VALUES、TABLE。',
                ],
                'connection' => [
                    'type'        => 'string',
                    'description' => '数据库连接名（可选），默认使用项目配置的默认连接。',
                ],
            ],
            'required' => ['sql'],
        ];
    }

    public function execute(array $params): string
    {
        $sql        = trim((string)($params['sql'] ?? ''));
        $connection = isset($params['connection']) ? trim((string)$params['connection']) : null;

        if ($sql === '') {
            return '错误：sql 参数不能为空。';
        }

        if (!$this->isEnabled()) {
            return '错误：execute_sql 工具已被配置禁用（mcp.security.allow_execute_sql = false）。';
        }

        // 安全检查：只允许只读指令
        $safetyError = $this->checkSqlSafety($sql);
        if ($safetyError !== null) {
            return $safetyError;
        }

        // 执行查询
        try {
            $rows = $this->runQuery($sql, $connection);
        } catch (\Throwable $e) {
            return $this->formatDbError($e);
        }

        if (empty($rows)) {
            return '查询执行成功，结果为空（0 行）。';
        }

        return $this->formatResultTable($rows);
    }

    /**
     * 检查 SQL 安全性，只允许只读指令
     *
     * @return string|null 返回 null 表示通过，返回字符串表示错误信息
     */
    private function checkSqlSafety(string $sql): ?string
    {
        $upper = strtoupper($sql);

        // 文件读写、加锁、基准测试等危险操作（无论出现在何处一律拒绝）
        foreach (['INTO OUTFILE', 'INTO DUMPFILE', 'LOAD_FILE', 'LOAD DATA', 'GET_LOCK', 'BENCHMARK('] as $bad) {
            if (str_contains($upper, $bad)) {
                return "安全限制：禁止包含 {$bad} 的语句。";
            }
        }

        // 多语句拦截：去掉尾部空白与分号后若仍含分号，视为多语句
        $noTrailing = rtrim($sql, " \t\r\n;");
        if (str_contains($noTrailing, ';')) {
            return '安全限制：不允许多语句执行。';
        }

        // 先剥离注释，避免 /* */ 或 -- 注释绕过首关键字检查
        $clean    = preg_replace('!/\*.*?\*/!s', ' ', $sql) ?? $sql;
        $clean    = preg_replace('/(--|#)[^\n]*/', ' ', $clean) ?? $clean;
        $stripped = trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);
        $command  = strtoupper(explode(' ', $stripped, 2)[0]);

        if (!in_array($command, self::ALLOWED_COMMANDS, true)) {
            $allowed = implode('、', self::ALLOWED_COMMANDS);
            return "安全限制：只允许只读查询。\n\n当前指令：{$command}\n允许的指令：{$allowed}";
        }

        // WITH 语句必须以 SELECT/VALUES/TABLE 结尾（防止 WITH...INSERT 等写操作）
        if ($command === 'WITH' && !$this->isReadOnlyCte($stripped)) {
            return "安全限制：WITH（CTE）语句末尾必须是 SELECT、VALUES 或 TABLE，不允许写操作。";
        }

        return null;
    }

    /**
     * 是否允许使用本工具（可在 config/mcp.php 关闭）
     */
    private function isEnabled(): bool
    {
        try {
            return $this->app->config->get('mcp.security.allow_execute_sql', true) !== false;
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * 验证 WITH...CTE 语句末尾是只读操作
     */
    private function isReadOnlyCte(string $sql): bool
    {
        // 提取最后一个括号块之后的关键字
        // 简单策略：去掉所有括号内容后，检查末尾主语句的第一个词
        $depth   = 0;
        $outside = '';
        $len     = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
            } elseif ($depth === 0) {
                $outside .= $ch;
            }
        }

        // 找括号外最后一个 SQL 关键字块
        $parts = array_filter(array_map('trim', preg_split('/\s+/', $outside) ?: []));
        $parts = array_values($parts);

        // 去掉 WITH、CTE 名称和 AS 等，找第一个实质关键字（在最后一个 AS 之后）
        $lastAsPos = -1;
        foreach ($parts as $idx => $part) {
            if (strtoupper($part) === 'AS') {
                $lastAsPos = $idx;
            }
        }

        $finalKeyword = strtoupper($parts[$lastAsPos + 1] ?? '');

        return in_array($finalKeyword, ['SELECT', 'VALUES', 'TABLE'], true);
    }

    /**
     * 使用 ThinkPHP Db 门面执行查询
     *
     * MCP 服务是常驻进程，长连接空闲超过 MySQL 的 wait_timeout 会被服务端单方面断开；
     * 而 PDOConnection::connect() 对已存在的连接直接复用、不会自动重连，
     * 下次查询就会报 2006 MySQL server has gone away。
     * 这里在识别到「连接已断」时，借 DbManager 的 force 参数重建连接实例后重试一次。
     *
     * @return array<int, array<string, mixed>>
     */
    private function runQuery(string $sql, ?string $connection): array
    {
        try {
            return $this->queryViaDb($sql, $connection, false);
        } catch (\Throwable $e) {
            if (!$this->isConnectionLost($e)) {
                throw $e;
            }

            // 连接已断：强制重建连接后重试一次（SQL 已通过只读校验，重试无副作用）
            return $this->queryViaDb($sql, $connection, true);
        }
    }

    /**
     * 通过 DbManager 执行查询
     *
     * @param bool $forceReconnect 为 true 时强制新建连接实例，绕开内部对死连接的复用
     * @return array<int, array<string, mixed>>
     */
    private function queryViaDb(string $sql, ?string $connection, bool $forceReconnect): array
    {
        /** @var \think\DbManager $db */
        $db = $this->app->db;

        $name = ($connection !== null && $connection !== '') ? $connection : null;

        // connect($name, true) 会走 DbManager::instance() → createConnection()，得到全新实例
        $result = $db->connect($name, $forceReconnect)->query($sql);

        // ThinkPHP query() 返回数组
        if (!is_array($result)) {
            return [];
        }

        return $result;
    }

    /**
     * 判断异常是否为「连接已断开」这类可重试错误
     */
    private function isConnectionLost(\Throwable $e): bool
    {
        $message = $e->getMessage();

        foreach (['gone away', 'Lost connection', 'Broken pipe'] as $needle) {
            if (stripos($message, $needle) !== false) {
                return true;
            }
        }

        if ($e instanceof \PDOException) {
            $driverCode = $e->errorInfo[1] ?? null;

            // 2006 server has gone away；2013 lost connection during query
            if (in_array((int)$driverCode, [2006, 2013], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 将查询结果格式化为紧凑 TSV 文本（制表符分隔，每行一条记录）
     *
     * @param array<int, array<string, mixed>> $rows
     */
    private function formatResultTable(array $rows): string
    {
        $totalRows   = count($rows);
        $truncated   = $totalRows > self::MAX_ROWS;
        $displayRows = $truncated ? array_slice($rows, 0, self::MAX_ROWS) : $rows;

        // 获取列名
        $columns = array_keys($displayRows[0]);

        $header = $truncated
            ? sprintf("查询结果：共 %d 行（仅显示前 %d 行）\n", $totalRows, self::MAX_ROWS)
            : sprintf("查询结果：共 %d 行\n", $totalRows);

        $lines = [implode("\t", $columns)];

        foreach ($displayRows as $row) {
            $cells = [];
            foreach ($columns as $col) {
                $value   = $this->formatCellValue($row[$col] ?? null);
                $value   = $this->sanitizeCell($value);
                $cells[] = $this->truncateCell($value, self::MAX_COL_WIDTH);
            }
            $lines[] = implode("\t", $cells);
        }

        return $header . implode("\n", $lines) . "\n";
    }

    /**
     * 格式化单元格值
     */
    private function formatCellValue(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return (string)$value;
    }

    /**
     * 清洗单元格值：换行符转义、制表符替换，避免破坏 TSV 行结构
     */
    private function sanitizeCell(string $value): string
    {
        $value = str_replace(["\r\n", "\r", "\n"], '\\n', $value);

        return str_replace("\t", ' ', $value);
    }

    /**
     * 截断超长单元格值
     */
    private function truncateCell(string $value, int $maxLen): string
    {
        if (mb_strlen($value) <= $maxLen) {
            return $value;
        }

        return mb_substr($value, 0, $maxLen - 3) . '...';
    }

    /**
     * 格式化数据库错误（不暴露连接密码等敏感信息）
     */
    private function formatDbError(\Throwable $e): string
    {
        $message = $e->getMessage();

        // 去除可能包含密码的连接字符串（如 PDO DSN）
        $message = preg_replace('/password=[^\s;]*/i', 'password=***', $message) ?? $message;
        $message = preg_replace('/:[^:@]*@/', ':***@', $message) ?? $message;

        return "数据库查询失败：{$message}\n\n类型：" . get_class($e);
    }
}
