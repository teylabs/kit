<?php

namespace Tey\Kit\Features\SessionUi;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tey\Kit\Features\SessionUi\Http\SessionStatusController;
use Tey\Kit\Features\Core\Registry;

/**
 * Per-group switches over session-ui's routes (and workspace-ui's, which keep session-ui's options): `kit.routes.session-ui.<group> => false` leaves that group's
 * routes and names out, every group but `tenant-invitations` and `account` on by default (those are `=> true` to turn on). Transitional: a host with its own invitation flow turns `invitations` off until it moves onto the kit's.
 * Fail closed: an unknown key or a non-boolean value is refused at boot, and the kit's own links to a group that is off are guarded with on().
 */
final class SessionUiRoutes
{
    /**
     * The groups: the invitation link (show, accept, the account it creates), the welcome steps (/welcome and its checklist), the passkey offer, the first-run demo's sign-in,
     * the tenant invitation link (`/invite/{token}`, a new owner's own workspace), and the account pages on a host without workspace-ui (`/me`, Profile and Password,
     * with Security under them: AccountRoutes), the two groups off by default.
     */
    public const array GROUPS = ['invitations', 'welcome', 'passkey-offer', 'demo-login', 'tenant-invitations', 'account'];

    /** Groups a host turns on (`=> true`): they add routes most hosts don't use, or pages the host scaffolds itself (`account`). */
    private const array OFF_BY_DEFAULT = ['tenant-invitations', 'account'];

    /** The feature-wide options every `kit.routes.<feature>` takes (FeaturesServiceProvider::routeOptions), and session-ui's own `check_path`. */
    private const array OPTIONS = ['enabled', 'prefix', 'middleware', 'name', 'check_path'];

    /** The session check's path (SessionStatusController) unless `kit.routes.session-ui.check_path` names another. */
    public const string CHECK_PATH = '/session';

    /** Deprecated: the session check's path before 0.187, still answered for this release (tabs opened before an upgrade ask it) and removed in the next. */
    public const string LEGACY_CHECK_PATH = '/kit/session';

    /** Refuses an unknown key or a non-boolean group switch under `kit.routes.session-ui`, naming the groups and options it accepts. */
    public static function validate(): void
    {
        foreach ((array) config('kit.routes.session-ui', []) as $key => $value) {
            if ($key === 'check_path') {
                self::checkPath();

                continue;
            }
            if (in_array($key, self::OPTIONS, true)) {
                continue;
            }
            if (! in_array($key, self::GROUPS, true)) {
                throw new InvalidArgumentException('Unknown key kit.routes.session-ui.'.$key.': the route groups are '.implode(', ', self::GROUPS).' and the options are '.implode(', ', self::OPTIONS).'.');
            }
            if (! is_bool($value)) {
                throw new InvalidArgumentException('kit.routes.session-ui.'.$key.' must be true or false, '.get_debug_type($value).' given.');
            }
        }
    }

    /**
     * `kit.routes.session-ui.check_path`: the path a kit form asks after a save comes back 419 (SessionStatusController), `/session` when unset. Absolute,
     * one or more plain segments (letters, digits, `.`, `_`, `~`, `-`), no trailing slash, query or route parameter; never moved by the group's prefix,
     * and shared to the client (the `pageSession` prop's `path`). Anything else stops the boot.
     */
    public static function checkPath(): string
    {
        $path = config('kit.routes.session-ui.check_path') ?? self::CHECK_PATH;
        if (! is_string($path) || preg_match('~^(/[A-Za-z0-9._\~-]+)+$~', $path) !== 1 || preg_match('~(^|/)\.\.?(/|$)~', $path) === 1) {
            throw new InvalidArgumentException('kit.routes.session-ui.check_path must be an absolute path such as "/session" (plain segments, no trailing slash, query or {parameter}), or null for "/session"; '.(is_string($path) ? '"'.$path.'"' : get_debug_type($path)).' given.');
        }

        return $path;
    }

    /**
     * Whether GET `check_path` reaches the session check, as the kit's routes load (at boot, and so at `route:cache`). A host route already at that path
     * stops the boot: the kit's would silently replace the host's page. A host route registered before it that merely matches it first (a `/{page}` or
     * `{any}` `.*` catch-all) only logs a warning naming check_path: the boot must go on (artisan, package:discover), and the failure is safe, since a kit
     * form reads the host's HTML answer as no answer and shows its `expired` line. `$existing` is the route at that path before the kit adds its own, if any.
     */
    public static function assertCheckRoute(Router $router, ?Route $existing): void
    {
        $path = self::checkPath();
        $ours = fn (?Route $route): bool => $route !== null && ltrim((string) $route->getControllerClass(), '\\') === SessionStatusController::class;
        if ($existing !== null && ! $ours($existing)) {
            throw new InvalidArgumentException('kit.routes.session-ui.check_path "'.$path.'" is already a route of the host\'s ('.$existing->getActionName().'), so the kit\'s session check would replace it. Set check_path to a free path.');
        }
        try {
            $matched = $router->getRoutes()->match(Request::create($path, 'GET'));
        } catch (HttpException) {
            $matched = null;
        }
        if (! $ours($matched)) {
            logger()->warning('kit.routes.session-ui.check_path "'.$path.'" does not reach the kit\'s session check: GET '.$path.' is answered by '.($matched?->getActionName() ?? 'no route').($matched === null ? '' : ' (/'.$matched->uri().')').', so a kit form\'s save refused 419 is never retried. Set check_path to a path no host route matches first.');
        }
    }

    /** Whether `$group`'s routes are registered: the routes as a whole are on and the group is not switched off. */
    public static function on(string $group): bool
    {
        if (! in_array($group, self::GROUPS, true)) {
            throw new LogicException('Unknown session-ui route group: '.$group);
        }
        self::validate();

        return config('kit.routes.session-ui.enabled', true) !== false && config('kit.routes.session-ui.'.$group, ! in_array($group, self::OFF_BY_DEFAULT, true)) === true;
    }

    /**
     * Whether the kit serves the account pages (`/me`, Profile, Password, with Security under Account): always with workspace-ui, which owns them, and on a
     * host without it (session-ui alone) only once `kit.routes.session-ui.account` is true.
     */
    public static function accountPages(): bool
    {
        $registry = app(Registry::class);

        return $registry->adopts('workspace-ui') || ($registry->adopts('session-ui') && self::on('account'));
    }
}
