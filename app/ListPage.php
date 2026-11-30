<?php
declare(strict_types=1);

final class ListPage
{
    public bool $hasNext = false;

    public function __construct(public readonly int $number = 1) {}

    public function fetch(Oracle $db, string $orderedSql, array $bind = [], int $size = 150): array
    {
        if ($this->number < 1 || $this->number > intdiv(PHP_INT_MAX, $size)) {
            throw new InputError('목록 페이지 번호를 확인하세요.');
        }
        $offset = ($this->number - 1) * $size;
        $rows = $db->all($orderedSql . ' OFFSET ' . $offset . ' ROWS FETCH NEXT ' . ($size + 1) . ' ROWS ONLY', $bind);
        $this->hasNext = count($rows) > $size;
        if ($this->hasNext) {
            array_pop($rows);
        }
        return $rows;
    }
}
