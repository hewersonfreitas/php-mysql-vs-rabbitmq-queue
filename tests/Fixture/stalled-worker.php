<?php

declare(strict_types=1);

/**
 * Takes one message with the real queue, stops at the chosen point and waits to be killed.
 * Usage: stalled-worker.php mysql|rabbitmq before-save|after-save
 */

use OrderQueue\Queue\QueueFactory;
use OrderQueue\Storage\MysqlConnection;
use OrderQueue\Storage\NotificationTable;
use OrderQueue\Worker\RetryPolicy;

require __DIR__ . '/../../vendor/autoload.php';

[, $queueName, $stopPoint] = $argv;

$stall = static function (): void {
    echo 'ready' . PHP_EOL;
    sleep(60);
};

$connection = (new MysqlConnection())->open();
$notifications = new NotificationTable($connection);
$retryPolicy = new RetryPolicy(
    (int) getenv('RETRY_FIRST_DELAY_MILLISECONDS'),
    (int) getenv('RETRY_AFTER_MILLISECONDS')
);
$queue = (new QueueFactory($retryPolicy))->create($queueName, $connection);

do {
    $message = $queue->reserve();
} while ($message === null);

if ($stopPoint === 'before-save') {
    $stall();
}

$queue->complete($message, static function () use ($notifications, $message, $stall): void {
    $notifications->save($message->orderId, $message->attempt);
    $stall();
});
