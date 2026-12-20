<?php

namespace Tey\Kit\Features\Workspaces\Tasks;

/**
 * Deprecated: the switch task that flushes Pennant's in-memory results (not under the `array` store, see flushes()) is Concierge's own from 0.18,
 * Tey\Concierge\Tenancy\Tasks\FlushFeatureCacheTask, with the same behaviour. This old name stays an alias of it, for a host whose
 * `multitenancy.switch_tenant_tasks` names it or that calls FlushFeatureCacheTask::flushes(); it is removed in a later release.
 */
class_alias(\Tey\Concierge\Tenancy\Tasks\FlushFeatureCacheTask::class, FlushFeatureCacheTask::class);
