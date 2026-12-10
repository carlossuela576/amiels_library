<?php
declare(strict_types=1);

namespace App\Core;

final class Paginator
{
    public int $total;
    public int $page;
    public int $perPage;
    public array $items;

    /**
     * @param string $sql base SELECT without LIMIT; $countSql SELECT COUNT(*) equivalent.
     */
    public function __construct(string $sql, string $countSql, array $params, int $page, int $perPage = 20)
    {
        $db = Database::get();
        $this->perPage = max(1, min(200, $perPage));
        $this->total = (int) $db->fetchColumn($countSql, $params);
        $this->page = max(1, min($page, $this->lastPage()));
        $offset = ($this->page - 1) * $this->perPage;
        $this->items = $db->fetchAll($sql . " LIMIT {$this->perPage} OFFSET {$offset}", $params);
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function from(): int
    {
        return $this->total === 0 ? 0 : ($this->page - 1) * $this->perPage + 1;
    }

    public function to(): int
    {
        return min($this->total, $this->page * $this->perPage);
    }
}
