<?php

declare(strict_types=1);

namespace OrderQueue\Queue;

final readonly class ReservedMessage
{
    /**
     * @param int $deliveryId Row id in MySQL, delivery tag in RabbitMQ.
     */
    public function __construct(public int $deliveryId, public int $orderId, public int $attempt)
    {
    }
}
