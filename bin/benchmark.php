<?php

declare(strict_types=1);

/**
 * One complete run: create orders, publish them, start the workers, check that nothing is missing.
 */

use OrderQueue\Queue\QueueFactory;
use OrderQueue\Storage\MysqlConnection;
use OrderQueue\Storage\NotificationTable;
use OrderQueue\Storage\OrderTable;
use OrderQueue\Worker\RetryPolicy;
use OrderQueue\Worker\WorkerPool;

require __DIR__ . '/../vendor/autoload.php';

// Often enough to notice the end, rare enough not to load the database being measured.
const CHECK_INTERVAL_MICROSECONDS = 500_000;
// Far above the expected time for 100,000 orders. Raise it for a much larger run.
const TIME_LIMIT_SECONDS = 600;

$options = getopt('', ['queue:', 'orders:', 'workers:']);
$queueName = $options['queue'] ?? '';
$positive = ['options' => ['min_range' => 1]];
$orderCount = filter_var($options['orders'] ?? 100000, FILTER_VALIDATE_INT, $positive);
$workerCount = filter_var($options['workers'] ?? 8, FILTER_VALIDATE_INT, $positive);

// getopt() ignores a misspelled option, which would start a run with the default values.
$hasUnknownOption = count($options) !== $argc - 1;

if (
    $hasUnknownOption
    || !in_array($queueName, ['mysql', 'rabbitmq'], true)
    || $orderCount === false
    || $workerCount === false
) {
    fwrite(STDERR, 'Usage: benchmark.php --queue=mysql|rabbitmq [--orders=100000] [--workers=8]' . PHP_EOL);
    exit(2);
}

$connection = (new MysqlConnection())->open();
$orders = new OrderTable($connection);
$notifications = new NotificationTable($connection);
$retryPolicy = new RetryPolicy(
    (int) getenv('RETRY_FIRST_DELAY_MILLISECONDS'),
    (int) getenv('RETRY_AFTER_MILLISECONDS')
);
$queue = (new QueueFactory($retryPolicy))->create($queueName, $connection);

$orders->recreate($orderCount);
$notifications->clear();
$queue->clear();

$publishStart = hrtime(true);
foreach ($orders->idBlocks() as $orderIds) {
    $queue->publish($orderIds);
}
$publishSeconds = (hrtime(true) - $publishStart) / 1e9;

$workers = new WorkerPool($queueName);
$deadline = time() + TIME_LIMIT_SECONDS;

try {
    $workers->start($workerCount);

    do {
        usleep(CHECK_INTERVAL_MICROSECONDS);
        $finished = $notifications->count() + $queue->countDead() >= $orderCount;
    } while (!$finished && $workers->countRunning() > 0 && time() < $deadline);
} finally {
    // Also when the check above fails, or the workers would keep running alone.
    $stoppedCleanly = $workers->stop();
}

$summary = $notifications->summary();
$dead = $queue->countDead();
$isBalanced = $summary['sent'] + $dead === $orderCount;

$report = [
    'queue' => $queueName,
    'orders' => $orderCount,
    'workers' => $workerCount,
    'retry delays' => implode(', ', $retryPolicy->delays()) . ' ms',
    'sent' => $summary['sent'],
    'dead' => $dead,
    'duplicates' => $summary['duplicates'],
    'publish' => sprintf('%.2f s', $publishSeconds),
    'consume' => sprintf('%.2f s', $summary['seconds']),
    'throughput' => sprintf('%.0f notifications/s', $summary['sent'] / max($summary['seconds'], 0.001)),
    'result' => match (true) {
        !$isBalanced => 'FAILED: sent + dead is different from orders',
        !$stoppedCleanly => 'FAILED: a worker ended with an error, see var/workers.log',
        default => 'OK: sent + dead = orders',
    },
];

foreach ($report as $label => $value) {
    echo str_pad($label, 15) . $value . PHP_EOL;
}

exit($isBalanced && $stoppedCleanly ? 0 : 1);
