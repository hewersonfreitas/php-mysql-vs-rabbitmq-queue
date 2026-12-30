# MySQL table or RabbitMQ: which queue do you need?

A PHP system that already has a database starts to collect slow work: notify a customer, sync stock, call a carrier API. **Is a table in the database enough as a queue, or is it time to add RabbitMQ?**

This repository runs the same workload on both, in plain PHP with mysqli, and compares the behaviour and the speed.

## Short answer

Start with the table. On one desktop machine it handled about 1,100 notifications per second, with no new service and no new library. It also has one advantage that RabbitMQ cannot offer: the message and its result are saved in the same transaction.

RabbitMQ was about 30% faster in this test. It makes sense when several systems need the same messages, when the database is already busy, or when you need more speed than the table gives.

## Run it

You need Docker with Compose, and Make.

```sh
make up                   # build the image, start MySQL and RabbitMQ, install dependencies, create the tables
make test                 # all tests, against the real MySQL and RabbitMQ
make benchmark-mysql      # 100,000 orders through the MySQL queue
make benchmark-rabbitmq   # 100,000 orders through RabbitMQ
make down                 # stop and delete everything
```

For a quick run: `make benchmark-mysql ORDERS=1000`.

## The path of a message

```mermaid
flowchart TD
    O["Orders"] -->|one message per order| Q[("Queue: MySQL table or RabbitMQ")]
    Q --> R["Worker reserves one message"]
    R --> S{"Send the notification"}
    S -->|sent| C["complete: save the result, then remove the message"]
    C --> N[("notifications table")]
    S -->|temporary failure| P{"Was it the 4th attempt?"}
    S -->|permanent failure| D[("Dead messages")]
    P -->|no| W["retryLater: attempt + 1, hidden for a delay"]
    P -->|yes| D
    W -->|delay ends| Q
    R -.->|worker dies: the message comes back| Q
    R -.->|invalid message, RabbitMQ only| D
```

When a worker dies, the message comes back after the 30-second reservation ends in MySQL, or as soon as the connection closes in RabbitMQ. In MySQL, saving the result and removing the message are one transaction. In RabbitMQ they are two steps.

With RabbitMQ, this code uses extra queues for two of these steps. A message that must wait goes to a queue where it expires after the delay (a TTL), and RabbitMQ then moves it back to the main queue. A message that the worker gives up on is refused, and RabbitMQ moves it to `orders.dead`, where it stays for inspection.

## How it works

Each order of a fictitious shop becomes one message, and each message becomes one notification. Sending is simulated. The order id decides the result, so both queues face the same failures:

| Orders | What happens |
|---|---|
| 90% | sent on the first attempt |
| 4% | fail three times, wait longer each time, then sent |
| 3% | the customer asks to retry later, then sent |
| 3% | never work, moved to the dead messages |

At the end, `sent + dead` must be equal to `orders`, or the command fails.

| Problem | MySQL table | RabbitMQ |
|---|---|---|
| Two workers want the same message | `SELECT ... FOR UPDATE SKIP LOCKED` | the broker gives it to one worker |
| Try again later | move `available_at` forward | one waiting queue for each delay |
| Give up | `state = 'dead'` | dead letter queue |
| The worker dies | the reservation expires after 30 seconds | the connection closes and the broker delivers again |

### The main difference

```text
MySQL:     BEGIN -> save notification -> delete message -> COMMIT    all or nothing
RabbitMQ:  save notification (COMMIT) -> ack                         two systems, two steps
```

If a worker dies between the two steps, RabbitMQ delivers the message again although the notification is already saved. The primary key on `notifications.order_id` stops a second row, and `duplicate_count` shows that it happened. With MySQL, the save is undone together with the message.

`testWorkerDyingBetweenSaveAndConfirm` kills a worker at that exact point: the count is 0 for MySQL and 1 for RabbitMQ.

## Reading order

1. [`Worker.php`](src/Worker/Worker.php): the loop that takes a message, sends it, and decides what to do next.
2. [`NotificationSender.php`](src/Worker/NotificationSender.php): the simulated call, with the same failures for both queues.
3. [`RetryPolicy.php`](src/Worker/RetryPolicy.php): how long to wait, and when to give up.
4. [`QueueInterface.php`](src/Queue/QueueInterface.php): what both queues must do.
5. [`MysqlQueue.php`](src/Queue/MysqlQueue.php): the queue as a table. Start with `reserve()` and `complete()`.
6. [`RabbitMqQueue.php`](src/Queue/RabbitMqQueue.php): the same methods with a broker. Compare `complete()` in both.
7. [`QueueTestCase.php`](tests/Integration/QueueTestCase.php): the tests that both queues must pass, including the ones that kill a worker.

The rest is support: `src/Storage` has the SQL for orders and notifications, `bin/worker.php` builds and runs one worker, `bin/benchmark.php` does one complete run, and `bin/migrate.php` applies the numbered files of `database/migrations`.

## Results

100,000 orders, 8 workers, three runs of each queue, alternating. Every run ended with 97,000 sent, 3,000 dead and 0 duplicates.

| Queue | Run 1 | Run 2 | Run 3 | Time to consume |
|---|---|---|---|---|
| MySQL | 1,155/s | 1,136/s | 1,138/s | 84 to 85 s |
| RabbitMQ | 1,483/s | 1,478/s | 1,483/s | 65 to 66 s |

Measured on 29 December 2026 with `make benchmark-mysql` and `make benchmark-rabbitmq`: AMD Ryzen 5 5600 (6 cores), 32 GB of memory, NVMe disk, Linux 6.18, Docker 29.10. PHP 8.5.13, MySQL 8.4.13 and RabbitMQ 4.4.1, with the default settings of their images. Throughput is notifications divided by the time between the first and the last one saved.

## When to use each one

**A MySQL table** when you already have the database, the work belongs to one system, and saving the result together with the message matters. There is nothing new to install, monitor or learn, and you can read the queue with a `SELECT`.

**RabbitMQ** when several systems consume the messages, when queue traffic would compete with the main database, or when workers must receive messages without asking the database all the time. The price is one more service, one library (`php-amqplib`, because PHP does not speak the protocol by itself) and consumers that accept repeated messages.

## Limits of this comparison

- In the MySQL run, the same database stores the queue and the results, so it does more work.
- All messages are published before the workers start. This measures how fast a full queue is emptied, not the delay of a message in normal use.
- Workers take one message at a time. It is easier to follow, but batches would probably be faster in both queues.
- The benchmark uses short retry delays: 100, 200 and 400 ms, and 1 s when the customer asks to wait. The normal values are 1, 2 and 4 s, and 30 s. The time includes these waits.
- Everything runs on one machine, with a single RabbitMQ node, so replication is not tested.
- The final check compares totals. It does not check each order.

Limits of the code:

- The benchmark empties its tables, and the tests also drop and recreate them. Run them through `make`, which uses the project's own database, never with the credentials of another one.
- No queue can make the external call part of the transaction. A worker that dies after sending and before saving sends again.
- This code uses one RabbitMQ queue for each delay, so only known delays are accepted. Since version 4.4, a quorum queue can hold a message until a given time without extra queues. This code does not use that.
- By default, RabbitMQ gives up on a message after more than 20 failed deliveries, such as a worker that dies while holding it. The MySQL table has no such limit: a message that always kills its worker would come back forever.
