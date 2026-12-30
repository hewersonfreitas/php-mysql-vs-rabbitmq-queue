<?php

declare(strict_types=1);

namespace OrderQueue\Tests\Integration;

use OrderQueue\Queue\QueueInterface;
use OrderQueue\Queue\ReservedMessage;
use OrderQueue\Storage\MysqlConnection;
use OrderQueue\Storage\NotificationTable;
use OrderQueue\Worker\NotificationSender;
use OrderQueue\Worker\RetryPolicy;
use OrderQueue\Worker\Worker;
use PHPUnit\Framework\TestCase;

final class WorkerTest extends TestCase
{
    public function testStopDuringAMessageFinishesItAndTakesNoOther(): void
    {
        $notifications = new NotificationTable((new MysqlConnection())->open());
        $notifications->clear();
        $queue = $this->createMock(QueueInterface::class);
        $worker = new Worker($queue, new NotificationSender(1000), new RetryPolicy(100, 1000), $notifications);

        $queue->expects($this->once())->method('reserve')->willReturn(new ReservedMessage(1, 1, 1));
        $queue->expects($this->once())->method('complete')->willReturnCallback(
            static function (ReservedMessage $message, callable $saveResult) use ($worker): void {
                $worker->stop();
                $saveResult();
            }
        );

        $worker->run();

        $this->assertSame(1, $notifications->count());
    }
}
