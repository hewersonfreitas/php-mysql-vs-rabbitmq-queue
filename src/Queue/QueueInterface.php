<?php

declare(strict_types=1);

namespace OrderQueue\Queue;

interface QueueInterface
{
    /**
     * Returns only after the messages are safely stored.
     *
     * @param int[] $orderIds
     */
    public function publish(array $orderIds): void;

    /**
     * Takes the next message, or returns null when none arrived after a short wait.
     */
    public function reserve(): ?ReservedMessage;

    /**
     * Saves the result and removes the message; each queue decides how close the two steps are.
     *
     * @param callable(): void $saveResult
     */
    public function complete(ReservedMessage $message, callable $saveResult): void;

    /**
     * Gives the message back with one more attempt, hidden until the delay ends.
     */
    public function retryLater(ReservedMessage $message, int $delayMilliseconds): void;

    public function moveToDead(ReservedMessage $message): void;

    public function countDead(): int;

    /**
     * Deletes every message, including the dead ones.
     */
    public function clear(): void;
}
