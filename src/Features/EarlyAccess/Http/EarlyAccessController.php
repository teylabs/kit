<?php

namespace Tey\Kit\Features\EarlyAccess\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Tey\Kit\Features\EarlyAccess\EarlyAccessFields;
use Tey\Kit\Features\EarlyAccess\EarlyAccessForm;
use Tey\Kit\Features\EarlyAccess\RequestEarlyAccess;

/** The early-access form's POST, for guests: validated from config, handed to the action, then back to the page, which thanks them in place of the form (or to `kit.early_access.thanks_url`). */
class EarlyAccessController
{
    public function store(Request $request, RequestEarlyAccess $requestEarlyAccess): RedirectResponse
    {
        // The bot trap first: a filled `website` is thanked as anyone, before any rule (a bot that sends no token is still answered the same).
        $trap = $request->input('website');
        if ($trap !== null && (! is_string($trap) || trim($trap) !== '')) {
            return $this->thanked($request);
        }
        $data = $request->all();
        if (is_string($data['email'] ?? null)) {
            $data['email'] = strtolower(trim($data['email']));
        }
        $input = Validator::make($data, EarlyAccessFields::rules(), EarlyAccessFields::messages())->validate();
        $requestEarlyAccess->handle($input, $request->getHost(), $request->ip(), isset($input['source']) ? (string) $input['source'] : null);

        return $this->thanked($request);
    }

    /**
     * Every outcome the guest sees as thanks (kept, a bot, a refused or unreachable check) answers alike: back to the page, or to `kit.early_access.thanks_url`
     * when set, with SENT and whether the box was ticked (UPDATES, read from the input, so a bot that ticked it reads the same).
     */
    private function thanked(Request $request): RedirectResponse
    {
        $url = config('kit.early_access.thanks_url');

        return (is_string($url) && $url !== '' ? redirect($url) : back())
            ->with(EarlyAccessForm::SENT, true)
            ->with(EarlyAccessForm::UPDATES, filter_var($request->input('wants_updates', false), FILTER_VALIDATE_BOOL));
    }
}
