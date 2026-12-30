<?php

declare(strict_types=1);

namespace OrderQueue\Tests\Unit;

use OrderQueue\Worker\NotificationSender;
use OrderQueue\Worker\PermanentFailure;
use OrderQueue\Worker\TemporaryFailure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NotificationSenderTest extends TestCase
{
    /**
     * @return array<string, array{int, int, string}>
     */
    public static function outcomes(): array
    {
        return [
            'success, first order' => [1, 1, 'sent'],
            'success, last bucket' => [89, 1, 'sent'],
            'temporary, third attempt' => [90, 3, 'temporary'],
            'temporary, fourth attempt' => [93, 4, 'sent'],
            'retry later, first attempt' => [94, 1, 'temporary'],
            'retry later, second attempt' => [96, 2, 'sent'],
            'permanent' => [97, 1, 'permanent'],
            'permanent, last bucket' => [99, 1, 'permanent'],
            'success, exact hundred' => [100, 1, 'sent'],
        ];
    }

    #[DataProvider('outcomes')]
    public function testOutcomeDependsOnlyOnOrderAndAttempt(int $orderId, int $attempt, string $expected): void
    {
        $outcome = 'sent';
        try {
            (new NotificationSender(30000))->send($orderId, $attempt);
        } catch (TemporaryFailure) {
            $outcome = 'temporary';
        } catch (PermanentFailure) {
            $outcome = 'permanent';
        }

        $this->assertSame($expected, $outcome);
    }

    public function testOnlyTheRetryLaterAnswerCarriesADelay(): void
    {
        $this->assertSame(30000, $this->failureFor(94)->retryAfterMilliseconds);
        $this->assertNull($this->failureFor(90)->retryAfterMilliseconds);
    }

    private function failureFor(int $orderId): TemporaryFailure
    {
        try {
            (new NotificationSender(30000))->send($orderId, 1);
        } catch (TemporaryFailure $failure) {
            return $failure;
        }

        $this->fail("Order $orderId should fail on the first attempt.");
    }
}
