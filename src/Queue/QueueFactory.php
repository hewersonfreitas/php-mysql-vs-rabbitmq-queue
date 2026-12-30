<?php

declare(strict_types=1);

namespace OrderQueue\Queue;

use InvalidArgumentException;
use mysqli;
use OrderQueue\Worker\RetryPolicy;
use PhpAmqpLib\Connection\AMQPStreamConnection;

final readonly class QueueFactory
{
    public function __construct(private RetryPolicy $retryPolicy)
    {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function create(string $name, mysqli $connection): QueueInterface
    {
        return match ($name) {
            'mysql' => new MysqlQueue($connection, (int) getenv('RESERVATION_MILLISECONDS')),
            'rabbitmq' => new RabbitMqQueue(
                new AMQPStreamConnection(
                    (string) getenv('RABBITMQ_HOST'),
                    5672,
                    (string) getenv('RABBITMQ_USER'),
                    (string) getenv('RABBITMQ_PASSWORD')
                ),
                $this->retryPolicy->delays()
            ),
            default => throw new InvalidArgumentException("Unknown queue: $name. Use mysql or rabbitmq."),
        };
    }
}
