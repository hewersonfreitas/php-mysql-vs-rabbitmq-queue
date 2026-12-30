<?php

declare(strict_types=1);

/**
 * One worker process. Usage: php bin/worker.php mysql|rabbitmq
 */

use OrderQueue\Queue\QueueFactory;
use OrderQueue\Storage\MysqlConnection;
use OrderQueue\Storage\NotificationTable;
use OrderQueue\Worker\NotificationSender;
use OrderQueue\Worker\RetryPolicy;
use OrderQueue\Worker\Worker;

require __DIR__ . '/../vendor/autoload.php';

$retryAfter = (int) getenv('RETRY_AFTER_MILLISECONDS');
$retryPolicy = new RetryPolicy((int) getenv('RETRY_FIRST_DELAY_MILLISECONDS'), $retryAfter);
// The queue and the notifications share this connection, so MySQL can commit both together.
$connection = (new MysqlConnection())->open();

try {
    $queue = (new QueueFactory($retryPolicy))->create($argv[1] ?? '', $connection);
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(2);
}

$worker = new Worker($queue, new NotificationSender($retryAfter), $retryPolicy, new NotificationTable($connection));

pcntl_async_signals(true);
pcntl_signal(SIGTERM, $worker->stop(...));
pcntl_signal(SIGINT, $worker->stop(...));

$worker->run();
