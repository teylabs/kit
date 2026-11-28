<?php

namespace Tey\Kit\Features\Deliver\Events;

use Illuminate\Database\Eloquent\Model;
use Tey\Kit\Features\Deliver\Contracts\Delivery;

/**
 * Dispatched after commit when a customer action (Delivery::customerAction()) ran on a delivery's link and its handler returned. `$action` is its name
 * (accept, decline). A listener that signs, queues or notifies hangs off this, so the action never depends on it. A customer action has no actor.
 */
final class CustomerActed
{
    public function __construct(public readonly string $definition, public readonly string $action, public readonly Model&Delivery $delivery) {}
}
