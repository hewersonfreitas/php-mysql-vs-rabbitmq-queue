<?php

declare(strict_types=1);

namespace OrderQueue\Tests\Unit;

use OrderQueue\Worker\RetryPolicy;
use PHPUnit\Framework\TestCase;

final class RetryPolicyTest extends TestCase
{
    public function testDelayDoublesAndStopsAfterTheFourthAttempt(): void
    {
        $policy = new RetryPolicy(1000, 30000);

        $this->assertSame(1000, $policy->delayAfter(1, null));
        $this->assertSame(2000, $policy->delayAfter(2, null));
        $this->assertSame(4000, $policy->delayAfter(3, null));
        $this->assertNull($policy->delayAfter(4, null));
    }

    public function testRequestedDelayWinsButDoesNotAddAttempts(): void
    {
        $policy = new RetryPolicy(1000, 30000);

        $this->assertSame(30000, $policy->delayAfter(1, 30000));
        $this->assertNull($policy->delayAfter(4, 30000));
    }

    public function testListsEveryDelayItCanReturn(): void
    {
        $this->assertSame([1000, 2000, 4000, 30000], (new RetryPolicy(1000, 30000))->delays());
    }
}
