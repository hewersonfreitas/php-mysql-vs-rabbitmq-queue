<?php

declare(strict_types=1);

namespace OrderQueue\Storage;

use Generator;
use mysqli;

final readonly class OrderTable
{
    // One statement per 500 rows keeps packets small and avoids one trip per order.
    private const BLOCK_SIZE = 500;
    private const STATUSES = ['paid', 'shipped', 'delivered'];

    public function __construct(private mysqli $connection)
    {
    }

    /**
     * Replaces the table content with orders 1 to $count.
     */
    public function recreate(int $count): void
    {
        $this->connection->query('TRUNCATE TABLE orders');

        foreach (array_chunk(range(1, $count), self::BLOCK_SIZE) as $ids) {
            $values = [];
            foreach ($ids as $id) {
                array_push($values, $id, self::STATUSES[$id % count(self::STATUSES)]);
            }
            $rows = implode(', ', array_fill(0, count($ids), '(?, ?)'));
            $this->connection->execute_query("INSERT INTO orders (id, status) VALUES $rows", $values);
        }
    }

    /**
     * Continues from the last id instead of using OFFSET, which gets slower on every page.
     *
     * @return Generator<int[]>
     */
    public function idBlocks(): Generator
    {
        $lastId = 0;

        while (true) {
            $rows = $this->connection->execute_query(
                'SELECT id FROM orders WHERE id > ? ORDER BY id LIMIT ' . self::BLOCK_SIZE,
                [$lastId]
            )->fetch_all(MYSQLI_ASSOC);

            if ($rows === []) {
                return;
            }

            $ids = array_map(intval(...), array_column($rows, 'id'));
            $lastId = $ids[array_key_last($ids)];

            yield $ids;
        }
    }
}
