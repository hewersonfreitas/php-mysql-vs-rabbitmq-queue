<?php

declare(strict_types=1);

namespace OrderQueue\Worker;

use RuntimeException;

final class WorkerPool
{
    private const LOG_FILE = __DIR__ . '/../../var/workers.log';

    /** @var resource[] */
    private array $processes = [];

    public function __construct(private readonly string $queueName)
    {
    }

    /**
     * @throws RuntimeException
     */
    public function start(int $count): void
    {
        if (!is_dir(dirname(self::LOG_FILE))) {
            mkdir(dirname(self::LOG_FILE));
        }

        // Each run starts a clean log, so an error in it belongs to this run.
        file_put_contents(self::LOG_FILE, '');

        for ($number = 0; $number < $count; $number++) {
            $process = proc_open(
                [PHP_BINARY, __DIR__ . '/../../bin/worker.php', $this->queueName],
                [['file', '/dev/null', 'r'], ['file', self::LOG_FILE, 'a'], ['file', self::LOG_FILE, 'a']],
                $pipes
            );

            if ($process === false) {
                throw new RuntimeException('Could not start a worker process.');
            }

            $this->processes[] = $process;
        }
    }

    public function countRunning(): int
    {
        return count(array_filter(
            $this->processes,
            static fn ($process): bool => proc_get_status($process)['running']
        ));
    }

    /**
     * @return bool False when any worker ended with an error.
     */
    public function stop(): bool
    {
        // Signal everyone first, so they all finish at the same time.
        foreach ($this->processes as $process) {
            proc_terminate($process, SIGTERM);
        }

        $exitCodes = array_map(proc_close(...), $this->processes);
        $this->processes = [];

        return array_filter($exitCodes) === [];
    }
}
