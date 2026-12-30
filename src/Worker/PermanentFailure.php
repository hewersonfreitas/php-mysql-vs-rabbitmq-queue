<?php

declare(strict_types=1);

namespace OrderQueue\Worker;

use RuntimeException;

final class PermanentFailure extends RuntimeException
{
}
