<?php

declare(strict_types=1);

namespace OrderQueue\Tests\Integration;

use OrderQueue\Queue\MysqlQueue;
use OrderQueue\Queue\QueueInterface;
use OrderQueue\Storage\MysqlConnection;
use RuntimeException;

final class MysqlQueueTest extends QueueTestCase
{
    private const SHORT_RESERVATION_MILLISECONDS = 100;
    private const LONGER_THAN_THE_RESERVATION_MICROSECONDS = 150_000;

    protected function queueName(): string
    {
        return 'mysql';
    }

    protected function expectedDuplicatesAfterCrash(): int
    {
        return 0;
    }

    protected function openQueue(): QueueInterface
    {
        return new MysqlQueue($this->connection, 500);
    }

    protected function closeQueue(): void
    {
        // Nothing to release: a MySQL reservation belongs to the row, not to the connection.
    }

    public function testTwoWorkersNeverTakeTheSameMessage(): void
    {
        $other = new MysqlQueue((new MysqlConnection())->open(), 3000);
        $this->queue->publish([1, 2]);

        $taken = [$this->queue->reserve()->orderId, $other->reserve()->orderId];

        $this->assertSame([1, 2], $taken);
        $this->assertNull($other->reserve());
    }

    public function testMessageLockedByAnotherWorkerIsSkippedWithoutWaiting(): void
    {
        $this->queue->publish([1, 2]);
        $other = (new MysqlConnection())->open();
        $other->begin_transaction();
        $other->query('SELECT id FROM queue_messages WHERE order_id = 1 FOR UPDATE');

        $this->assertSame(2, $this->queue->reserve()->orderId);

        $other->rollback();
    }

    public function testExpiredReservationIsSavedOnceEvenWithTwoWorkers(): void
    {
        $slow = new MysqlQueue($this->connection, self::SHORT_RESERVATION_MILLISECONDS);
        $fast = new MysqlQueue((new MysqlConnection())->open(), self::SHORT_RESERVATION_MILLISECONDS);
        $slow->publish([1]);

        $slowMessage = $slow->reserve();
        usleep(self::LONGER_THAN_THE_RESERVATION_MICROSECONDS);
        $fastMessage = $fast->reserve();
        $this->assertSame($slowMessage->deliveryId, $fastMessage->deliveryId);

        $save = fn () => $this->notifications->save(1, 1);
        $fast->complete($fastMessage, $save);
        $slow->complete($slowMessage, $save);

        $this->assertSame(1, $this->notifications->summary()['sent']);
        $this->assertSame(1, $this->notifications->summary()['duplicates']);
        $this->assertSame('0', (string) $this->connection->query('SELECT COUNT(*) FROM queue_messages')->fetch_column());
    }

    public function testLateWorkerCannotAddASecondAttempt(): void
    {
        $queue = new MysqlQueue($this->connection, self::SHORT_RESERVATION_MILLISECONDS);
        $queue->publish([1]);
        $late = $queue->reserve();
        usleep(self::LONGER_THAN_THE_RESERVATION_MICROSECONDS);
        $current = $queue->reserve();

        $queue->retryLater($current, 100);
        $queue->retryLater($late, 100);
        usleep(self::LONGER_THAN_THE_RESERVATION_MICROSECONDS);

        $this->assertSame(2, $queue->reserve()->attempt);
    }

    public function testLateWorkerCannotKillAMessageScheduledAgain(): void
    {
        $queue = new MysqlQueue($this->connection, self::SHORT_RESERVATION_MILLISECONDS);
        $queue->publish([1]);
        $late = $queue->reserve();
        usleep(self::LONGER_THAN_THE_RESERVATION_MICROSECONDS);
        $queue->retryLater($queue->reserve(), 100);

        $queue->moveToDead($late);

        $this->assertSame(0, $queue->countDead());
    }

    public function testFailedSaveKeepsTheMessageInTheQueue(): void
    {
        $queue = new MysqlQueue($this->connection, self::SHORT_RESERVATION_MILLISECONDS);
        $queue->publish([1]);
        $message = $queue->reserve();

        try {
            $queue->complete($message, function (): void {
                $this->notifications->save(1, 1);
                throw new RuntimeException('Save failed.');
            });
            $this->fail('The failure must reach the caller.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Save failed.', $exception->getMessage());
        }

        $this->assertSame(0, $this->notifications->count());
        usleep(self::LONGER_THAN_THE_RESERVATION_MICROSECONDS);
        $this->assertSame(1, $queue->reserve()->orderId);
    }
}
