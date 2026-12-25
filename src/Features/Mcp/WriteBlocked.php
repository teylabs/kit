<?php

namespace Tey\Kit\Features\Mcp;

use RuntimeException;

/** A write the host's WriteGuard refused: the code `write_blocked`, with the host's reason. */
final class WriteBlocked extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('write_blocked');
    }
}
