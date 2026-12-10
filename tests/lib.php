<?php
declare(strict_types=1);

/** Minimal test harness (no external dependencies). */
final class AssertionFailed extends RuntimeException
{
}

function ok(bool $cond, string $msg = 'assertion failed'): void
{
    $GLOBALS['__assertions'] = ($GLOBALS['__assertions'] ?? 0) + 1;
    if (!$cond) {
        throw new AssertionFailed($msg);
    }
}

function eq(mixed $expected, mixed $actual, string $msg = ''): void
{
    ok($expected === $actual, ($msg ? "$msg — " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

/** Assert that $fn throws $class (optionally with a message containing $contains, case-insensitive). */
function throws(callable $fn, string $class, ?string $contains = null, string $msg = ''): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        ok($e instanceof $class, ($msg ? "$msg — " : '') . "expected $class, got " . get_class($e) . ': ' . $e->getMessage());
        if ($contains !== null) {
            ok(stripos($e->getMessage(), $contains) !== false, ($msg ? "$msg — " : '') . "message \"{$e->getMessage()}\" should contain \"$contains\"");
        }
        return;
    }
    ok(false, ($msg ? "$msg — " : '') . "expected $class to be thrown");
}

final class TestRunner
{
    private array $results = [];
    private string $section = '';
    private float $start;

    public function __construct()
    {
        $this->start = microtime(true);
    }

    public function section(string $name): void
    {
        $this->section = $name;
        echo "\n== $name ==\n";
    }

    public function test(string $name, callable $fn): void
    {
        $GLOBALS['__assertions'] = 0;
        $t = microtime(true);
        try {
            $fn();
            $status = 'PASS';
            $detail = $GLOBALS['__assertions'] . ' assertion(s)';
        } catch (AssertionFailed $e) {
            $status = 'FAIL';
            $detail = $e->getMessage();
        } catch (Throwable $e) {
            $status = 'ERROR';
            $detail = get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
        }
        $ms = (int) round((microtime(true) - $t) * 1000);
        $this->results[] = ['section' => $this->section, 'name' => $name, 'status' => $status, 'detail' => $detail, 'ms' => $ms];
        $mark = $status === 'PASS' ? "\033[32mPASS\033[0m" : "\033[31m$status\033[0m";
        echo sprintf("  %s  %s%s\n", $mark, $name, $status === 'PASS' ? " ({$detail})" : "\n        → $detail");
    }

    public function finish(string $jsonFile): int
    {
        $pass = count(array_filter($this->results, fn ($r) => $r['status'] === 'PASS'));
        $total = count($this->results);
        printf("\n%d/%d tests passed in %.1fs\n", $pass, $total, microtime(true) - $this->start);
        @file_put_contents($jsonFile, json_encode(['run_at' => date('c'), 'passed' => $pass, 'total' => $total, 'results' => $this->results], JSON_PRETTY_PRINT));
        return $pass === $total ? 0 : 1;
    }
}
