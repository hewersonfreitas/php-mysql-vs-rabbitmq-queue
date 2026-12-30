<?php

declare(strict_types=1);

namespace OrderQueue\Tests\Integration;

use InvalidArgumentException;
use OrderQueue\Queue\MysqlQueue;
use OrderQueue\Queue\QueueFactory;
use OrderQueue\Queue\RabbitMqQueue;
use OrderQueue\Storage\MysqlConnection;
use OrderQueue\Worker\RetryPolicy;
use PHPUnit\Framework\TestCase;

final class QueueFactoryTest extends TestCase
{
    public function testCreatesTheQueueByName(): void
    {
        $factory = new QueueFactory(new RetryPolicy(100, 1000));
        $connection = (new MysqlConnection())->open();

        $this->assertInstanceOf(MysqlQueue::class, $factory->create('mysql', $connection));
        $this->assertInstanceOf(RabbitMqQueue::class, $factory->create('rabbitmq', $connection));
    }

    public function testRefusesAnUnknownName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown queue: other. Use mysql or rabbitmq.');

        (new QueueFactory(new RetryPolicy(100, 1000)))->create('other', (new MysqlConnection())->open());
    }
}
