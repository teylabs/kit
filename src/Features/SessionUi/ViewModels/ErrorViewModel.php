<?php

namespace Tey\Kit\Features\SessionUi\ViewModels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Core\ErrorPage;
use Tey\Kit\Features\Core\ViewModels\PageViewModel;

/**
 * Props for pages/Workspace/Error/Page.vue.
 *
 * @purpose Anyone who hit an error: understand it and find the way back.
 */
#[TypeScript]
final class ErrorViewModel extends PageViewModel
{
    /** Marks the request as an error page as soon as one is built, whoever renders it: no trail and no breakout strip (ErrorPage). */
    public function __construct(private string $title, private int $status, private string $message, private string $recovery_url, private string $recovery_label, private string $home_url = '/', private ?string $code = null)
    {
        ErrorPage::mark(request());
    }

    public function title(): string
    {
        return $this->title;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function message(): string
    {
        return $this->message;
    }

    public function recovery_url(): string
    {
        return $this->recovery_url;
    }

    public function recovery_label(): string
    {
        return $this->recovery_label;
    }

    /** The viewer's way home, for the guest page's "Go to the home page": `kit.errors.guest_home_url` for a guest. */
    public function home_url(): string
    {
        return $this->home_url;
    }

    /** The refusal's code (`session_changed`, `workspace_changed`, `http_404`, a registered code), so a kit form can tell a stale page's 409 from another. */
    public function code(): ?string
    {
        return $this->code;
    }
}
