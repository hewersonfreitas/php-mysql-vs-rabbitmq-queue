<?php

declare(strict_types=1);

namespace OrderQueue\Tests\Integration;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class BenchmarkOptionsTest extends TestCase
{
    #[TestWith(['--queue=other'])]
    #[TestWith(['--orders=10'])]
    #[TestWith(['--queue=mysql --orders=0'])]
    #[TestWith(['--queue=mysql --orders=abc'])]
    #[TestWith(['--queue=mysql --workers=-1'])]
    #[TestWith(['--queue=mysql --orders=10 --worker=1'])]
    public function testInvalidOptionsShowTheUsage(string $options): void
    {
        exec(PHP_BINARY . ' ' . __DIR__ . "/../../bin/benchmark.php $options 2>&1", $output, $exitCode);
        $text = implode(PHP_EOL, $output);

        $this->assertSame(2, $exitCode, $text);
        $this->assertStringContainsString('Usage:', $text);
        $this->assertStringNotContainsString('Stack trace', $text);
    }
}
