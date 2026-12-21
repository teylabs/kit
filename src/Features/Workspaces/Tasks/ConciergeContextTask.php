<?php

namespace Tey\Kit\Features\Workspaces\Tasks;

/**
 * Deprecated: the switch task that enters Concierge's current workspace (and the permission team) is Concierge's own from 0.18,
 * Tey\Concierge\Tenancy\Tasks\ConciergeContextTask, with the same behaviour. This old name stays an alias of it, for a host whose
 * `multitenancy.switch_tenant_tasks` names it; it is removed in a later release.
 */
class_alias(\Tey\Concierge\Tenancy\Tasks\ConciergeContextTask::class, ConciergeContextTask::class);
