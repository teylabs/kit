<?php

namespace Tey\Kit\Features\Workspaces;

/**
 * Deprecated: granting the runtime role every table again after each migrate is Concierge's own, Tey\Concierge\Tenancy\RuntimeGrants, which
 * Concierge listens with once WorkspacesProvider turns its RLS on from `kit.tenancy.rls`. Unit tests opt in with `kit.deploy.sync_in_tests` (read at
 * boot as `concierge.tenancy.rls.grant_in_tests`). This old name stays an alias of it; it is removed in a later release.
 */
class_alias(\Tey\Concierge\Tenancy\RuntimeGrants::class, RuntimeGrants::class);
