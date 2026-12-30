<?php

declare(strict_types=1);

namespace OrderQueue\Tests\Integration;

use mysqli;
use OrderQueue\Storage\MysqlConnection;
use OrderQueue\Storage\NotificationTable;
use PHPUnit\Framework\TestCase;

final class MigrationTest extends TestCase
{
    private mysqli $connection;

    protected function setUp(): void
    {
        $this->connection = (new MysqlConnection())->open();
        $this->dropTables();
    }

    protected function tearDown(): void
    {
        // The other tests need the tables, even when a test here stops halfway.
        $this->dropTables();
        $this->migrate();
        $this->connection->close();
    }

    public function testEmptyDatabaseGetsEveryTableInOrder(): void
    {
        $this->assertSame(
            [
                'Applying 001_create_orders.sql',
                'Applying 002_create_queue_messages.sql',
                'Applying 003_create_notifications.sql',
                'Applying 004_drop_order_status.sql',
            ],
            $this->migrate()
        );
        $this->assertSame(['notifications', 'orders', 'queue_messages', 'schema_migrations'], $this->tables());
        $this->assertSame(['id'], $this->columnsOfOrders());
    }

    public function testSecondRunChangesNothing(): void
    {
        $this->migrate();
        $notifications = new NotificationTable($this->connection);
        $notifications->save(1, 1);

        $this->assertSame(['Nothing to apply.'], $this->migrate());
        $this->assertSame(1, $notifications->count());
    }

    public function testOnlyTheMissingFileIsApplied(): void
    {
        $this->migrate();
        $this->connection->query('DROP TABLE notifications');
        $this->connection->query("DELETE FROM schema_migrations WHERE name = '003_create_notifications.sql'");

        $this->assertSame(['Applying 003_create_notifications.sql'], $this->migrate());
    }

    public function testFailedFileIsNotRecordedAndStopsTheRun(): void
    {
        $this->connection->query('CREATE TABLE queue_messages (id INT)');

        $this->migrate(expectedExitCode: 255);

        $applied = $this->connection->query('SELECT name FROM schema_migrations')->fetch_all();
        $this->assertSame([['001_create_orders.sql']], $applied);
        $this->assertNotContains('notifications', $this->tables());
    }

    private function dropTables(): void
    {
        $this->connection->query('DROP TABLE IF EXISTS schema_migrations, orders, queue_messages, notifications');
    }

    /**
     * @return string[] The lines printed by the script.
     */
    private function migrate(int $expectedExitCode = 0): array
    {
        exec(PHP_BINARY . ' ' . __DIR__ . '/../../bin/migrate.php 2>/dev/null', $output, $exitCode);
        $this->assertSame($expectedExitCode, $exitCode, implode(PHP_EOL, $output));

        return $output;
    }

    /**
     * @return string[]
     */
    private function tables(): array
    {
        return array_column($this->connection->query('SHOW TABLES')->fetch_all(), 0);
    }

    /**
     * @return string[]
     */
    private function columnsOfOrders(): array
    {
        return array_column($this->connection->query('SHOW COLUMNS FROM orders')->fetch_all(), 0);
    }
}
