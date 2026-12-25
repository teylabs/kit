<?php

namespace Tey\Kit\Features\Mcp;

use Illuminate\Database\Eloquent\Model;
use Laravel\Mcp\Server\Tool;
use Tey\Kit\Features\Core\Principal;

/** The kit's WriteGuard: every workspace may write. */
final class AllowWrites implements WriteGuard
{
    public function refuse(Model $workspace, Principal $principal, Tool $tool): ?string
    {
        return null;
    }
}
