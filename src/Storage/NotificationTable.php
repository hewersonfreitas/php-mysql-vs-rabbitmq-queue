<?php

declare(strict_types=1);

namespace OrderQueue\Storage;

use mysqli;

final readonly class NotificationTable
{
    public function __construct(private mysqli $connection)
    {
    }

    /**
     * Saving the same order twice keeps the first row and counts the repetition.
     */
    public function save(int $orderId, int $attempts): void
    {
        $this->connection->execute_query(
            'INSERT INTO notifications (order_id, attempts, sent_at) VALUES (?, ?, UTC_TIMESTAMP(6))
             ON DUPLICATE KEY UPDATE duplicate_count = duplicate_count + 1',
            [$orderId, $attempts]
        );
    }

    public function count(): int
    {
        return (int) $this->connection->query('SELECT COUNT(*) FROM notifications')->fetch_column();
    }

    /**
     * @return array{sent: int, duplicates: int, seconds: float} Seconds between the first and the last saved row.
     */
    public function summary(): array
    {
        $row = $this->connection->query(
            'SELECT COUNT(*) AS sent, COALESCE(SUM(duplicate_count), 0) AS duplicates,
                    COALESCE(TIMESTAMPDIFF(MICROSECOND, MIN(sent_at), MAX(sent_at)), 0) / 1000000 AS seconds
             FROM notifications'
        )->fetch_assoc();

        return [
            'sent' => (int) $row['sent'],
            'duplicates' => (int) $row['duplicates'],
            'seconds' => (float) $row['seconds'],
        ];
    }

    public function clear(): void
    {
        $this->connection->query('TRUNCATE TABLE notifications');
    }
}
