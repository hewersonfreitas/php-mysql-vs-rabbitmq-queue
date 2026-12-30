<?php

declare(strict_types=1);

namespace OrderQueue\Worker;

use RuntimeException;

final class TemporaryFailure extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $retryAfterMilliseconds = null)
    {
        parent::__construct($message);
    }
}
