<?php

namespace Tey\Kit\Features\Settings\Http;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Features\Core\Http\OperationForm;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\Routing\AuthorizedBy;
use Tey\Kit\Features\Core\Toast;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\Settings\Data\MailStopView;
use Tey\Kit\Features\Settings\Data\PlatformMailView;
use Tey\Kit\Features\Settings\Mail\PlatformMail;
use Tey\Kit\Features\Settings\ViewModels\EditPlatformMailViewModel;
use Tey\Kit\Features\Workspaces\Workspaces;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/**
 * Settings › Platform mail: the mailing address and credit line at the foot of the platform's mail, and "Send them again" for an address that stopped a sender's
 * mail and asked for it back, for its operators. Anyone else gets a 404.
 */
#[AuthorizedBy(PlatformMail::class)]
class PlatformMailController
{
    private function principal(Request $request): Principal
    {
        $user = $request->user();
        abort_unless(Users::is($user), 401);
        $principal = new Principal((int) $user->getKey());
        abort_unless(PlatformMail::allows($principal), 404);

        return $principal;
    }

    public function show(Request $request, int $workspace): mixed
    {
        $principal = $this->principal($request);
        $view = PlatformMailView::of(PlatformMail::saved(), PlatformMail::defaults());
        // The lookup's GET, or the address Send them again flashed on its way back (never in the URL it redirects to).
        $lookup = mb_substr(trim((string) $request->query('address', $request->hasSession() ? $request->session()->get(PlatformMailStopController::LOOKUP, '') : '')), 0, 254);
        $stops = $lookup === '' ? [] : PlatformMail::stops($principal, $lookup);
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($request->has('address') ? ['address' => $lookup, 'stops' => $stops] : $view);
        }
        $url = WorkspaceUrl::to($workspace, 'settings/platform-mail', 'settings');
        $sendAgain = fn (array $stop): MailStopView => new MailStopView($stop['sender'], $stop['workspace'], $stop['created_at'], new Action('Send them again', WorkspaceUrl::to($workspace, 'settings/platform-mail/stops', 'settings'), 'delete',
            confirm: ['title' => 'Send them again?', 'description' => $stop['sender'].' will email '.mb_strtolower($lookup).' again'.($stop['workspace'] !== null ? ' for workspace '.$stop['workspace'] : '').'. Do this only when they asked for it.', 'label' => 'Send them again'],
            key: 'send-again', ariaLabel: 'Send them again for '.$stop['sender']));

        return Inertia::render('Workspace/Settings/PlatformMail/Page', new EditPlatformMailViewModel(
            app(Registry::class)->settingsSectionLabel('workspace', 'platform-mail') ?? 'Platform mail',
            $view,
            new Action('Save', $url, 'put'),
            $lookup,
            array_map($sendAgain, $stops),
            $url,
        ));
    }

    public function update(Request $request, int $workspace): mixed
    {
        $principal = $this->principal($request);
        // Only the fields the form sends reach the operation; a stray browser field is dropped, not refused.
        $input = OperationForm::input($request, PlatformMail::FIELDS);
        $saved = OperationForm::run($request, fn () => Workspaces::run($workspace, function () use ($principal, $input): array {
            return app(PlatformMail::class)->save($principal, $input);
        }));
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($saved);
        }
        Toast::success('Platform mail saved.')->from('save');

        return redirect(WorkspaceUrl::to($workspace, 'settings/platform-mail', 'settings'));
    }
}
