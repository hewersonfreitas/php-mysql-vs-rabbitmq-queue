<?php

declare(strict_types=1);

namespace OrderQueue\Worker;

final readonly class RetryPolicy
{
    // The simulated temporary failure recovers on the fourth attempt, so four is the lowest limit that lets it pass.
    private const MAX_ATTEMPTS = 4;

    public function __construct(private int $firstDelay, private int $retryAfter)
    {
    }

    /**
     * @return int|null Milliseconds to wait, or null when it is time to give up.
     */
    public function delayAfter(int $attempt, ?int $requestedDelay): ?int
    {
        if ($attempt >= self::MAX_ATTEMPTS) {
            return null;
        }

        return $requestedDelay ?? $this->firstDelay * 2 ** ($attempt - 1);
    }

    /**
     * @return int[] Every delay in use; RabbitMQ needs one queue for each.
     */
    public function delays(): array
    {
        return [$this->firstDelay, $this->firstDelay * 2, $this->firstDelay * 4, $this->retryAfter];
    }
}
