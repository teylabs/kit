<?php

namespace Tey\Kit\Features\Workspaces;

/**
 * Deprecated: the queue's job runner with RLS on is Concierge's own, Tey\Concierge\Tenancy\RlsQueuedHandler, which Concierge binds as the queue's
 * CallQueuedHandler once WorkspacesProvider turns its RLS on from `kit.tenancy.rls`. A tenant-aware job runs in its workspace's transaction (the
 * tenant spatie restored, else it fails closed with `rls_workspace_required`); any other job runs with no workspace id, also when run synchronously
 * inside a workspace. This old name stays an alias of it, with `tenantAware()`; it is removed in a later release.
 */
class_alias(\Tey\Concierge\Tenancy\RlsQueuedHandler::class, RlsQueuedHandler::class);
