<?php

namespace Tey\Kit\Features\SessionUi;

use InertiaUI\Modal\Modal;
use Symfony\Component\HttpFoundation\Response;

/**
 * `Inertia::modal()` with a document title on a direct visit (a refresh, a shared link). A modal's props are its own ViewModel, with no `layout`, so the
 * shell had no `layout.documentTitle` and the tab showed the product name alone. Opened directly, with no modal request header, a modal without a `layout`
 * of its own gets one that holds only `documentTitle`: the page's own name (PageTitle::name), else its string `title` prop, else its breadcrumbs, as on any
 * page. A modal opened from a page is unchanged: the page beneath keeps the title.
 */
final class ModalPage extends Modal
{
    public function toResponse($request): Response
    {
        if ($request->header(self::HEADER_MODAL) === null && is_array($this->props) && ! array_key_exists('layout', $this->props)) {
            if (! is_string($request->attributes->get('kit.page_title')) && is_string($this->props['title'] ?? null) && trim($this->props['title']) !== '') {
                PageTitle::name($this->props['title'], $request);
            }
            $this->props['layout'] = ['documentTitle' => app(PageTitle::class)->forRequest($request)];
        }

        return parent::toResponse($request);
    }
}
