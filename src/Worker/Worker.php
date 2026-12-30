<?php

declare(strict_types=1);

namespace OrderQueue\Worker;

use OrderQueue\Queue\QueueInterface;
use OrderQueue\Queue\ReservedMessage;
use OrderQueue\Storage\NotificationTable;
use RuntimeException;

final class Worker
{
    private bool $stopping = false;

    public function __construct(
        private readonly QueueInterface $queue,
        private readonly NotificationSender $sender,
        private readonly RetryPolicy $retryPolicy,
        private readonly NotificationTable $notifications
    ) {
    }

    public function run(): void
    {
        while (!$this->stopping) {
            $message = $this->queue->reserve();

            if ($message !== null) {
                $this->handle($message);
            }
        }
    }

    /**
     * Lets the current message finish, then run() returns.
     */
    public function stop(): void
    {
        $this->stopping = true;
    }

    private function handle(ReservedMessage $message): void
    {
        try {
            $this->sender->send($message->orderId, $message->attempt);
        } catch (PermanentFailure $failure) {
            $this->giveUp($message, $failure);

            return;
        } catch (TemporaryFailure $failure) {
            $this->tryAgain($message, $failure);

            return;
        }

        $this->queue->complete(
            $message,
            fn () => $this->notifications->save($message->orderId, $message->attempt)
        );
    }

    private function tryAgain(ReservedMessage $message, TemporaryFailure $failure): void
    {
        $delay = $this->retryPolicy->delayAfter($message->attempt, $failure->retryAfterMilliseconds);

        if ($delay === null) {
            $this->giveUp($message, $failure);

            return;
        }

        $this->queue->retryLater($message, $delay);
    }

    private function giveUp(ReservedMessage $message, RuntimeException $failure): void
    {
        error_log(sprintf(
            'Order %d moved to dead after attempt %d: %s',
            $message->orderId,
            $message->attempt,
            $failure->getMessage()
        ));
        $this->queue->moveToDead($message);
    }
}
