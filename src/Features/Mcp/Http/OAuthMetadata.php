<?php

namespace Tey\Kit\Features\Mcp\Http;

use RuntimeException;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Mcp\Capability;
use Tey\Kit\Features\Mcp\Operations\WorkspaceConnection;

/**
 * What the OAuth discovery documents share. The issuer is `mcp.authorization_server` when a host sets it, else this app's URL; either way it must be this app
 * (the authorize and token endpoints beside it are Passport's here), so an issuer on another origin is refused rather than advertised with endpoints it does not serve.
 */
final class OAuthMetadata
{
    public static function issuer(): string
    {
        $issuer = config('mcp.authorization_server');
        if (! is_string($issuer) || $issuer === '') {
            return url('/');
        }
        $own = parse_url(url('/'));
        $set = parse_url($issuer);
        if (! is_array($set) || ! is_array($own) || strtolower((string) ($set['scheme'] ?? '')) !== strtolower((string) ($own['scheme'] ?? '')) || strtolower((string) ($set['host'] ?? '')) !== strtolower((string) ($own['host'] ?? '')) || ($set['port'] ?? null) !== ($own['port'] ?? null) || isset($set['query']) || isset($set['fragment'])) {
            throw new RuntimeException('mcp.authorization_server must be this app\'s own origin ('.url('/').'), since its authorize and token endpoints are served here: '.$issuer);
        }

        return rtrim($issuer, '/');
    }

    /**
     * The scopes advertised (`scopes_supported`) and offered at consent: every registered token scope but those in unserved(). Passport still knows every scope,
     * so a client asking for one of those is not refused; consent drops it.
     *
     * @return list<string>
     */
    public static function scopes(): array
    {
        return array_values(array_diff(array_keys(app(Registry::class)->tokenScopes()), self::unserved()));
    }

    /**
     * The scopes whose tools are all turned off (`kit.mcp.tools`, or a ServedBeside tool not served): a registered tool is admitted under each, and no served
     * tool is. A scope no tool names (mcp:use, mcp:act) is never one, nor is the connection ability, which every narrow grant needs.
     *
     * @return list<string>
     */
    public static function unserved(): array
    {
        $registry = app(Registry::class);
        $scope = fn (string $tool): string => (string) (Capability::of($tool)?->scope ?? (defined($tool.'::ABILITY') ? $tool::ABILITY : ''));
        $named = array_map($scope, $registry->registeredTools());
        $served = array_map($scope, $registry->mcpTools());

        return array_values(array_unique(array_diff($named, $served, ['', WorkspaceConnection::baseAbility()])));
    }
}
