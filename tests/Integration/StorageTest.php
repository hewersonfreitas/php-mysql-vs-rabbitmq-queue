<?php

declare(strict_types=1);

namespace OrderQueue\Tests\Integration;

use OrderQueue\Storage\MysqlConnection;
use OrderQueue\Storage\NotificationTable;
use OrderQueue\Storage\OrderTable;
use PHPUnit\Framework\TestCase;

final class StorageTest extends TestCase
{
    public function testOrdersAreReadInBlocksWithoutGaps(): void
    {
        $orders = new OrderTable((new MysqlConnection())->open());
        $orders->recreate(1200);

        $blocks = iterator_to_array($orders->idBlocks(), false);

        $this->assertSame([500, 500, 200], array_map(count(...), $blocks));
        $this->assertSame(range(1, 1200), array_merge(...$blocks));
    }

    public function testRecreateReplacesTheOldOrders(): void
    {
        $orders = new OrderTable((new MysqlConnection())->open());
        $orders->recreate(10);
        $orders->recreate(3);

        $this->assertSame([[1, 2, 3]], iterator_to_array($orders->idBlocks(), false));
    }

    public function testSavingTheSameOrderTwiceKeepsOneRowAndCountsTheRepetition(): void
    {
        $notifications = new NotificationTable((new MysqlConnection())->open());
        $notifications->clear();

        $notifications->save(5, 1);
        $notifications->save(5, 1);

        $this->assertSame(1, $notifications->count());
        $this->assertSame(1, $notifications->summary()['duplicates']);
    }

    public function testSummaryOfAnEmptyTableIsZero(): void
    {
        $notifications = new NotificationTable((new MysqlConnection())->open());
        $notifications->clear();

        $this->assertSame(['sent' => 0, 'duplicates' => 0, 'seconds' => 0.0], $notifications->summary());
    }
}
