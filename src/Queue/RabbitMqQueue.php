<?php

declare(strict_types=1);

namespace OrderQueue\Queue;

use InvalidArgumentException;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use RuntimeException;

final class RabbitMqQueue implements QueueInterface
{
    private const MAIN_QUEUE = 'orders';
    private const DEAD_QUEUE = 'orders.dead';
    // How long reserve() waits for a message before the worker checks if it should stop.
    private const IDLE_WAIT_SECONDS = 0.05;
    // A healthy broker confirms in milliseconds; after this long, failing is better than hanging.
    private const CONFIRM_TIMEOUT_SECONDS = 10;

    private readonly AMQPChannel $channel;
    private ?AMQPMessage $received = null;
    private bool $consuming = false;

    /**
     * @param int[] $retryDelays Milliseconds; each one gets its own waiting queue.
     */
    public function __construct(AMQPStreamConnection $connection, private readonly array $retryDelays)
    {
        $this->channel = $connection->channel();
        $this->channel->confirm_select();
        $this->channel->set_nack_handler(
            static fn () => throw new RuntimeException('RabbitMQ refused a published message.')
        );
        // One unconfirmed message per worker, the same as in the MySQL queue.
        $this->channel->basic_qos(0, 1, false);
        $this->declareQueues();
    }

    public function publish(array $orderIds): void
    {
        foreach ($orderIds as $orderId) {
            $this->send(self::MAIN_QUEUE, $orderId, 1);
        }
        $this->channel->wait_for_pending_acks(self::CONFIRM_TIMEOUT_SECONDS);
    }

    public function reserve(): ?ReservedMessage
    {
        $this->startConsuming();
        $this->received = null;

        try {
            $this->channel->wait(null, false, self::IDLE_WAIT_SECONDS);
        } catch (AMQPTimeoutException) {
            // Nothing arrived in time: the queue is empty for now.
            return null;
        }

        if ($this->received === null) {
            return null;
        }

        $body = json_decode($this->received->getBody(), true);
        $orderId = $body['order_id'] ?? null;
        $attempt = $body['attempt'] ?? null;

        // RabbitMQ accepts any text. A message that breaks one worker would come back and break the others too.
        // 255 is the highest attempt the notifications table can store.
        if (!is_int($orderId) || !is_int($attempt) || $orderId < 1 || $attempt < 1 || $attempt > 255) {
            error_log('Invalid message moved to dead, delivery ' . $this->received->getDeliveryTag());
            $this->channel->basic_nack($this->received->getDeliveryTag());

            return null;
        }

        return new ReservedMessage($this->received->getDeliveryTag(), $orderId, $attempt);
    }

    public function complete(ReservedMessage $message, callable $saveResult): void
    {
        // Two systems, two steps. A worker that dies between them makes the message come back.
        $saveResult();
        $this->channel->basic_ack($message->deliveryId);
    }

    public function retryLater(ReservedMessage $message, int $delayMilliseconds): void
    {
        // Without the "mandatory" flag, the broker confirms a message sent to a missing queue and drops it.
        if (!in_array($delayMilliseconds, $this->retryDelays, true)) {
            throw new InvalidArgumentException("No waiting queue for a delay of $delayMilliseconds ms.");
        }

        // Publish first, ack after: dying in between repeats the message instead of losing it.
        $this->send($this->retryQueue($delayMilliseconds), $message->orderId, $message->attempt + 1);
        $this->channel->wait_for_pending_acks(self::CONFIRM_TIMEOUT_SECONDS);
        $this->channel->basic_ack($message->deliveryId);
    }

    public function moveToDead(ReservedMessage $message): void
    {
        $this->channel->basic_nack($message->deliveryId);
    }

    public function countDead(): int
    {
        [, $messageCount] = $this->channel->queue_declare(self::DEAD_QUEUE, true);

        return $messageCount;
    }

    public function clear(): void
    {
        // Same order as the messages travel, so none escapes to a queue that was already emptied.
        $queues = [...array_map($this->retryQueue(...), $this->retryDelays), self::MAIN_QUEUE, self::DEAD_QUEUE];

        foreach ($queues as $queue) {
            $this->channel->queue_purge($queue);
        }
    }

    private function declareQueues(): void
    {
        $this->declareQueue(self::DEAD_QUEUE, []);
        $this->declareQueue(self::MAIN_QUEUE, $this->forwardTo(self::DEAD_QUEUE));

        // One queue per delay: a message only expires at the head, so a 30 s one would hold back the 1 s ones.
        foreach ($this->retryDelays as $delay) {
            $this->declareQueue(
                $this->retryQueue($delay),
                ['x-message-ttl' => $delay] + $this->forwardTo(self::MAIN_QUEUE)
            );
        }
    }

    /**
     * @param array<string, int|string> $arguments
     */
    private function declareQueue(string $name, array $arguments): void
    {
        // A quorum queue confirms only after the message is flushed to disk, like a MySQL commit.
        $table = new AMQPTable(['x-queue-type' => 'quorum'] + $arguments);
        $this->channel->queue_declare($name, false, true, false, false, false, $table);
    }

    /**
     * Where refused or expired messages go. The default strategy may lose them on the way.
     *
     * @return array<string, string>
     */
    private function forwardTo(string $queue): array
    {
        return [
            'x-dead-letter-exchange' => '',
            'x-dead-letter-routing-key' => $queue,
            'x-dead-letter-strategy' => 'at-least-once',
            'x-overflow' => 'reject-publish',
        ];
    }

    private function retryQueue(int $delay): string
    {
        return self::MAIN_QUEUE . '.retry.' . $delay;
    }

    private function send(string $queue, int $orderId, int $attempt): void
    {
        $body = json_encode(['order_id' => $orderId, 'attempt' => $attempt], JSON_THROW_ON_ERROR);
        $message = new AMQPMessage($body, ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]);
        $this->channel->basic_publish($message, '', $queue);
    }

    /**
     * Waits for the first reserve(), so a process that only publishes never holds a message.
     */
    private function startConsuming(): void
    {
        if ($this->consuming) {
            return;
        }

        $this->channel->basic_consume(self::MAIN_QUEUE, callback: function (AMQPMessage $message): void {
            $this->received = $message;
        });
        $this->consuming = true;
    }
}
