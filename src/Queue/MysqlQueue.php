<?php

declare(strict_types=1);

namespace OrderQueue\Queue;

use mysqli;
use Throwable;

final readonly class MysqlQueue implements QueueInterface
{
    // Pause when the queue is empty, so idle workers do not flood the database.
    private const IDLE_WAIT_MICROSECONDS = 50_000;

    /**
     * @param mysqli $connection The same connection used to save results; one transaction covers both.
     * @param int $reservationMilliseconds Must be longer than the slowest send, or a second worker takes the message.
     */
    public function __construct(private mysqli $connection, private int $reservationMilliseconds)
    {
    }

    public function publish(array $orderIds): void
    {
        if ($orderIds === []) {
            return;
        }

        $rows = implode(', ', array_fill(0, count($orderIds), "(?, 1, 'ready', UTC_TIMESTAMP(6))"));
        $this->connection->execute_query(
            "INSERT INTO queue_messages (order_id, attempt, state, available_at) VALUES $rows",
            $orderIds
        );
    }

    public function reserve(): ?ReservedMessage
    {
        $this->connection->begin_transaction();
        // SKIP LOCKED: a row being taken by another worker is ignored instead of waited for.
        $row = $this->connection->execute_query(
            "SELECT id, order_id, attempt FROM queue_messages
             WHERE state = 'ready' AND available_at <= UTC_TIMESTAMP(6)
             ORDER BY available_at, id LIMIT 1 FOR UPDATE SKIP LOCKED"
        )->fetch_assoc();

        if ($row === null) {
            $this->connection->commit();
            usleep(self::IDLE_WAIT_MICROSECONDS);

            return null;
        }

        $this->connection->execute_query(
            'UPDATE queue_messages SET available_at = UTC_TIMESTAMP(6) + INTERVAL ? MICROSECOND WHERE id = ?',
            [$this->reservationMilliseconds * 1000, $row['id']]
        );
        $this->connection->commit();

        return new ReservedMessage((int) $row['id'], (int) $row['order_id'], (int) $row['attempt']);
    }

    public function complete(ReservedMessage $message, callable $saveResult): void
    {
        $this->connection->begin_transaction();

        try {
            $saveResult();
            $this->connection->execute_query('DELETE FROM queue_messages WHERE id = ?', [$message->deliveryId]);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollback();
            throw $exception;
        }
    }

    public function retryLater(ReservedMessage $message, int $delayMilliseconds): void
    {
        // Matching the attempt ignores a worker that lost its reservation after the message was postponed.
        $this->connection->execute_query(
            'UPDATE queue_messages
             SET attempt = attempt + 1, available_at = UTC_TIMESTAMP(6) + INTERVAL ? MICROSECOND
             WHERE id = ? AND attempt = ?',
            [$delayMilliseconds * 1000, $message->deliveryId, $message->attempt]
        );
    }

    public function moveToDead(ReservedMessage $message): void
    {
        $this->connection->execute_query(
            "UPDATE queue_messages SET state = 'dead' WHERE id = ? AND attempt = ?",
            [$message->deliveryId, $message->attempt]
        );
    }

    public function countDead(): int
    {
        return (int) $this->connection->query(
            "SELECT COUNT(*) FROM queue_messages WHERE state = 'dead'"
        )->fetch_column();
    }

    public function clear(): void
    {
        $this->connection->query('TRUNCATE TABLE queue_messages');
    }
}
