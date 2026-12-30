<?php

declare(strict_types=1);

namespace OrderQueue\Worker;

final readonly class NotificationSender
{
    public function __construct(private int $retryAfterMilliseconds)
    {
    }

    /**
     * Simulates the call to the customer. The result depends only on the order id,
     * so both queues face exactly the same failures: 90% pass, 4% fail three times,
     * 3% ask to come back later, 3% never work.
     *
     * @throws TemporaryFailure
     * @throws PermanentFailure
     */
    public function send(int $orderId, int $attempt): void
    {
        $bucket = $orderId % 100;

        if ($bucket >= 97) {
            throw new PermanentFailure('Customer address does not exist.');
        }

        if ($bucket >= 94 && $attempt === 1) {
            throw new TemporaryFailure('Customer asked to retry later.', $this->retryAfterMilliseconds);
        }

        if ($bucket >= 90 && $bucket <= 93 && $attempt <= 3) {
            throw new TemporaryFailure('Customer endpoint timed out.');
        }
    }
}
