<?php

declare(strict_types=1);

namespace OrderQueue\Tests\Integration;

use mysqli;
use OrderQueue\Queue\QueueInterface;
use OrderQueue\Queue\ReservedMessage;
use OrderQueue\Storage\MysqlConnection;
use OrderQueue\Storage\NotificationTable;
use OrderQueue\Worker\WorkerPool;
use PHPUnit\Framework\TestCase;

/**
 * The behaviour both queues must share. Each queue runs every test in this class.
 */
abstract class QueueTestCase extends TestCase
{
    private const WAIT_LIMIT_SECONDS = 15;

    protected mysqli $connection;
    protected NotificationTable $notifications;
    protected QueueInterface $queue;

    abstract protected function queueName(): string;

    /**
     * How many repetitions remain when a worker dies after saving and before confirming.
     */
    abstract protected function expectedDuplicatesAfterCrash(): int;

    abstract protected function openQueue(): QueueInterface;

    abstract protected function closeQueue(): void;

    protected function setUp(): void
    {
        $this->connection = (new MysqlConnection())->open();
        $this->notifications = new NotificationTable($this->connection);
        $this->notifications->clear();
        $this->queue = $this->openQueue();
        $this->queue->clear();
    }

    protected function tearDown(): void
    {
        $this->closeQueue();
        $this->connection->close();
    }

    public function testNewMessageStartsAtTheFirstAttempt(): void
    {
        $this->queue->publish([7]);

        $message = $this->waitForMessage();

        $this->assertSame([7, 1], [$message->orderId, $message->attempt]);
    }

    public function testPublishingNothingLeavesTheQueueEmpty(): void
    {
        $this->queue->publish([]);

        $this->assertNull($this->queue->reserve());
    }

    public function testCompletedMessageIsSavedAndLeavesTheQueue(): void
    {
        $this->queue->publish([1]);
        $this->queue->complete($this->waitForMessage(), fn () => $this->notifications->save(1, 1));

        $this->assertSame(1, $this->notifications->count());
        $this->assertQueueStaysEmpty();
    }

    public function testDelayedMessageComesBackOnlyAfterTheDelay(): void
    {
        $this->queue->publish([1]);
        $first = $this->waitForMessage();
        $this->queue->retryLater($first, 1000);
        $postponedAt = microtime(true);

        $this->assertNull($this->queue->reserve());
        $second = $this->waitForMessage();

        // 50 ms of tolerance: the delay starts in the server, slightly before this process reads its clock.
        $this->assertGreaterThan(0.95, microtime(true) - $postponedAt);
        $this->assertSame([1, 2], [$second->orderId, $second->attempt]);
    }

    public function testDeadMessageIsCountedAndNotDeliveredAgain(): void
    {
        $this->queue->publish([1]);
        $this->queue->moveToDead($this->waitForMessage());

        $this->waitUntil(fn (): bool => $this->queue->countDead() === 1);
        $this->assertQueueStaysEmpty();
    }

    public function testClearRemovesReadyDelayedAndDeadMessages(): void
    {
        $this->queue->publish([1]);
        $this->queue->moveToDead($this->waitForMessage());
        $this->waitUntil(fn (): bool => $this->queue->countDead() === 1);
        $this->queue->publish([2]);
        $this->queue->retryLater($this->waitForMessage(), 400);
        $this->queue->publish([3]);

        // Closing first gives back any message this process is holding.
        $this->closeQueue();
        $this->queue = $this->openQueue();
        $this->queue->clear();

        $this->assertSame(0, $this->queue->countDead());
        $this->assertQueueStaysEmpty();
    }

    /**
     * Waits past the reservation and the delays, and reconnects, so a message that is only hidden shows up.
     */
    private function assertQueueStaysEmpty(): void
    {
        $this->closeQueue();
        $this->queue = $this->openQueue();
        usleep(600_000);

        $this->assertNull($this->queue->reserve());
    }

    public function testMessageComesBackWhenTheWorkerDiesBeforeSaving(): void
    {
        $this->queue->publish([1]);
        $this->killWorkerAt('before-save');
        $this->assertSame(0, $this->notifications->count());

        $this->runOneWorkerUntil(fn (): bool => $this->notifications->count() === 1);

        $this->assertSame(0, $this->notifications->summary()['duplicates']);
    }

    /**
     * The central idea: MySQL undoes the result together with the queue row, RabbitMQ cannot.
     */
    public function testWorkerDyingBetweenSaveAndConfirm(): void
    {
        $duplicates = $this->expectedDuplicatesAfterCrash();
        $this->queue->publish([1]);
        $this->killWorkerAt('after-save');
        // MySQL rolled the row back (0); RabbitMQ had already committed it (1).
        $this->assertSame($duplicates, $this->notifications->count());

        $this->runOneWorkerUntil(
            fn (): bool => $this->notifications->count() === 1
                && $this->notifications->summary()['duplicates'] === $duplicates
        );

        $this->assertSame(1, $this->notifications->count());
    }

    public function testSeveralWorkersLoseNothingAndRepeatNothing(): void
    {
        exec(
            PHP_BINARY . ' ' . __DIR__ . "/../../bin/benchmark.php --queue={$this->queueName()} --orders=1000 --workers=4 2>&1",
            $output,
            $exitCode
        );

        $this->assertSame(0, $exitCode, implode(PHP_EOL, $output));
        $this->assertSame(970, $this->notifications->summary()['sent']);
        $this->assertSame(0, $this->notifications->summary()['duplicates']);
        $this->assertSame(30, $this->queue->countDead());
        // 90% pass at once, 3% on the second attempt, 4% on the fourth.
        $this->assertSame([[1, 900], [2, 30], [4, 40]], $this->countByAttempts());
    }

    /**
     * @return list<array{int, int}> Pairs of attempts and number of orders.
     */
    private function countByAttempts(): array
    {
        return array_map(
            static fn (array $row): array => array_map(intval(...), $row),
            $this->connection->query(
                'SELECT attempts, COUNT(*) FROM notifications GROUP BY attempts ORDER BY attempts'
            )->fetch_all()
        );
    }

    private function killWorkerAt(string $stopPoint): void
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../Fixture/stalled-worker.php', $this->queueName(), $stopPoint],
            [1 => ['pipe', 'w']],
            $pipes
        );
        $read = [$pipes[1]];
        $write = $except = null;
        $this->assertSame(1, stream_select($read, $write, $except, 10), 'The worker did not take the message.');
        $this->assertSame('ready', trim((string) fgets($pipes[1])));

        proc_terminate($process, SIGKILL);
        fclose($pipes[1]);
        proc_close($process);
    }

    /**
     * @param callable(): bool $condition
     */
    private function runOneWorkerUntil(callable $condition): void
    {
        $pool = new WorkerPool($this->queueName());
        $pool->start(1);

        try {
            $this->waitUntil($condition);
        } finally {
            $stoppedCleanly = $pool->stop();
        }

        $this->assertTrue($stoppedCleanly, 'SIGTERM must let the worker finish and exit with 0.');
    }

    protected function waitForMessage(): ReservedMessage
    {
        $message = null;
        $this->waitUntil(function () use (&$message): bool {
            $message = $this->queue->reserve();

            return $message !== null;
        });

        return $message;
    }

    /**
     * @param callable(): bool $condition
     */
    protected function waitUntil(callable $condition): void
    {
        $deadline = microtime(true) + self::WAIT_LIMIT_SECONDS;

        while (!$condition()) {
            if (microtime(true) > $deadline) {
                $this->fail('The expected state was not reached in ' . self::WAIT_LIMIT_SECONDS . ' seconds.');
            }
            usleep(20_000);
        }
    }
}
