<?php

namespace Tey\Kit\Features\EarlyAccess\Models;

use Illuminate\Database\Eloquent\Model;

/** Someone who asked for early access on a public page. Platform data, not a workspace's: no workspace_id, read only by operators. */
class EarlyAccessRequest extends Model
{
    protected $table = 'early_access_requests';

    protected $guarded = ['id'];

    protected $casts = ['answers' => 'array', 'wants_updates' => 'boolean', 'verified' => 'boolean', 'last_contacted_at' => 'datetime'];

    /** An operator wrote to or heard from this person: the retention prune (kit.early_access.retention_months) counts again from now. */
    public function recordContact(): void
    {
        $this->forceFill(['last_contacted_at' => now()])->save();
    }
}
