<?php

namespace Tey\Kit\Features\Settings\Integrations\Mcp;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Tey\Kit\Features\Mcp\ConsentGate;
use Tey\Kit\Features\Mcp\GatedByCapability;
use Tey\Kit\Features\Settings\Mail\WorkspaceMailIdentity;
use Throwable;

/** Parity with Settings → Email sending: the sender name, from mode and address, the custom domain's status and DNS records, the reply-to, the sign-off and the mailing address. */
#[IsReadOnly]
final class ReadMailIdentity extends Tool
{
    use GatedByCapability;

    public const ABILITY = 'settings.read';

    protected string $name = 'workspace_mail_identity_read';

    protected string $description = 'Read the approved workspace\'s email sending settings: sender name, from address, custom domain status and DNS records, reply-to, sign-off and mailing address. guide names the domain\'s DNS host (detected from its nameservers) with its steps, and lists each record as typed there with its own status (pending, verified or failed), plus an optional DMARC record.';

    public function handle(Request $request): mixed
    {
        if ($request->all() !== []) {
            return Response::error('unknown_arguments');
        }
        try {
            return Response::structured(app(WorkspaceMailIdentity::class)->read(app(ConsentGate::class)->admit('settings.read')[0])->toArray());
        } catch (Throwable $e) {
            return Response::error(app(ConsentGate::class)->refusal($e)['error']);
        }
    }
}
