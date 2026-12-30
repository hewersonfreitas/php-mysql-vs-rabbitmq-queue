<?php

declare(strict_types=1);

namespace OrderQueue\Tests\Integration;

use InvalidArgumentException;
use OrderQueue\Queue\QueueInterface;
use OrderQueue\Queue\RabbitMqQueue;
use PhpAmqpLib\Connection\AMQPStreamConnection;

final class RabbitMqQueueTest extends QueueTestCase
{
    private AMQPStreamConnection $broker;

    protected function queueName(): string
    {
        return 'rabbitmq';
    }

    protected function expectedDuplicatesAfterCrash(): int
    {
        return 1;
    }

    protected function openQueue(): QueueInterface
    {
        $this->broker = new AMQPStreamConnection(
            (string) getenv('RABBITMQ_HOST'),
            5672,
            (string) getenv('RABBITMQ_USER'),
            (string) getenv('RABBITMQ_PASSWORD')
        );

        return new RabbitMqQueue($this->broker, [100, 200, 400, 1000]);
    }

    protected function closeQueue(): void
    {
        // A forgotten consumer would keep taking messages from the next test.
        $this->broker->close();
    }

    public function testUnknownDelayIsRefusedInsteadOfLosingTheMessage(): void
    {
        $this->queue->publish([1]);
        $message = $this->waitForMessage();

        $this->expectException(InvalidArgumentException::class);
        $this->queue->retryLater($message, 1234);
    }

    public function testMessageHeldByALostConnectionIsDeliveredAgain(): void
    {
        $this->queue->publish([1]);
        $this->waitForMessage();

        $this->closeQueue();
        $this->queue = $this->openQueue();

        $this->assertSame(1, $this->waitForMessage()->orderId);
    }
}
