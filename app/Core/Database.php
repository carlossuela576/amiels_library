<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;
use Throwable;

/**
 * Thin PDO wrapper. Always uses native prepared statements.
 * transaction() supports nesting via a depth counter (inner calls join the outer transaction).
 */
final class Database
{
    private static ?Database $instance = null;
    private PDO $pdo;
    private int $depth = 0;

    public function __construct(array $cfg, bool $withDatabase = true)
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;%scharset=%s',
            $cfg['host'],
            $cfg['port'],
            $withDatabase ? 'dbname=' . $cfg['database'] . ';' : '',
            $cfg['charset'] ?? 'utf8mb4'
        );
        $this->pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);
        // Keep DB session time consistent with PHP time zone.
        $offset = (new \DateTime())->format('P');
        $this->pdo->exec("SET time_zone = '{$offset}'");
        $this->pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    }

    public static function get(): Database
    {
        if (self::$instance === null) {
            self::$instance = new Database(Config::get('db'));
        }
        return self::$instance;
    }

    public static function setInstance(?Database $db): void
    {
        self::$instance = $db;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $key = is_int($k) ? $k + 1 : (str_starts_with((string) $k, ':') ? $k : ':' . $k);
            // Ignore named parameters that the statement does not use (lets callers share filter arrays).
            if (is_string($key) && !preg_match('/' . preg_quote($key, '/') . '(?![A-Za-z0-9_])/', $sql)) {
                continue;
            }
            $type = match (true) {
                is_int($v)  => PDO::PARAM_INT,
                is_bool($v) => PDO::PARAM_BOOL,
                $v === null => PDO::PARAM_NULL,
                default     => PDO::PARAM_STR,
            };
            $stmt->bindValue($key, $v, $type);
        }
        $stmt->execute();
        return $stmt;
    }

    public function fetch(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    public function fetchColumn(string $sql, array $params = []): mixed
    {
        $v = $this->query($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            $table,
            implode(',', array_map(fn ($c) => "`$c`", $cols)),
            implode(',', array_map(fn ($c) => ":$c", $cols))
        );
        $this->query($sql, $data);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $set = [];
        $params = [];
        foreach ($data as $col => $val) {
            $set[] = "`$col` = :set_$col";
            $params["set_$col"] = $val;
        }
        $sql = sprintf('UPDATE `%s` SET %s WHERE %s', $table, implode(', ', $set), $where);
        return $this->query($sql, array_merge($params, $whereParams))->rowCount();
    }

    /**
     * Run $fn inside a transaction. Nested calls join the outer transaction.
     * @template T
     * @param callable(Database):T $fn
     * @return T
     */
    public function transaction(callable $fn): mixed
    {
        if ($this->depth === 0) {
            $this->pdo->beginTransaction();
        }
        $this->depth++;
        try {
            $result = $fn($this);
            $this->depth--;
            if ($this->depth === 0) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            $this->depth--;
            if ($this->depth === 0 && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    /** Atomically take the next value of a named sequence (row-locked). */
    public function nextSequence(string $name): int
    {
        return $this->transaction(function (Database $db) use ($name): int {
            $db->query('INSERT IGNORE INTO sequences (name, next_value) VALUES (:n, 1)', ['n' => $name]);
            $v = (int) $db->fetchColumn('SELECT next_value FROM sequences WHERE name = :n FOR UPDATE', ['n' => $name]);
            $db->query('UPDATE sequences SET next_value = next_value + 1 WHERE name = :n', ['n' => $name]);
            return $v;
        });
    }

    /** Build "IN (:p0,:p1,...)" placeholders. Returns [sqlFragment, params]. */
    public static function in(array $values, string $prefix = 'p'): array
    {
        if ($values === []) {
            return ['(NULL)', []];
        }
        $ph = [];
        $params = [];
        foreach (array_values($values) as $i => $v) {
            $ph[] = ":{$prefix}{$i}";
            $params["{$prefix}{$i}"] = $v;
        }
        return ['(' . implode(',', $ph) . ')', $params];
    }
}
