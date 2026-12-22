<?php

namespace Tey\Kit\Features\Access\Concerns;

use Illuminate\Database\Eloquent\Model;
use Tey\Concierge\Contracts\Workspace;
use Tey\Kit\Features\Workspaces\Workspaces;

/**
 * For a policy that checks a record in its workspace: the workspace without a query when it is already at hand. A policy on an index or a dashboard card
 * checks many records of the current workspace, and `$record->workspace` read the same row once per record.
 */
trait ResolvesRecordWorkspace
{
    /**
     * The record's workspace, by its workspace column (`workspaceColumn()`, else `workspace_id`): its loaded `workspace` relation when that is the one the
     * column names; else the current workspace when the column holds its key; else the relation, read. Null, which a check denies, when the column is empty
     * or names no workspace. It never assumes the current workspace, or a loaded relation, without the id matching.
     */
    protected function workspaceOf(Model $record): ?Workspace
    {
        $id = $record->getAttribute(method_exists($record, 'workspaceColumn') ? $record::workspaceColumn() : 'workspace_id');
        if ($id === null || $id === '') {
            return null;
        }
        $is = fn (mixed $workspace): bool => $workspace instanceof Workspace && (string) $workspace->getKey() === (string) $id;
        $loaded = $record->relationLoaded('workspace') ? $record->getRelation('workspace') : null;
        if ($is($loaded)) {
            return $loaded;
        }
        $current = Workspaces::current();
        if ($is($current)) {
            return $current;
        }
        // Not loaded (loaded now, and kept on the record), or loaded for another id, the column changed since: read the one the column names.
        $workspace = ! method_exists($record, 'workspace') ? null : ($record->relationLoaded('workspace') ? $record->workspace()->first() : $record->getAttribute('workspace'));

        return $is($workspace) ? $workspace : null;
    }
}
