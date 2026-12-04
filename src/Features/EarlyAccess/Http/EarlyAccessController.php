<?php

namespace Tey\Kit\Features\EarlyAccess\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Tey\Kit\Features\EarlyAccess\EarlyAccessFields;
use Tey\Kit\Features\EarlyAccess\EarlyAccessForm;
use Tey\Kit\Features\EarlyAccess\RequestEarlyAccess;

/** The early-access form's POST, for guests: validated from config, handed to the action, then back to the page, which thanks them in place of the form. */
class EarlyAccessController
{
    public function store(Request $request, RequestEarlyAccess $requestEarlyAccess): RedirectResponse
    {
        // The bot trap first: a filled `website` is thanked as anyone, before any rule (a bot that sends no token is still answered the same).
        $trap = $request->input('website');
        if ($trap !== null && (! is_string($trap) || trim($trap) !== '')) {
            return back()->with(EarlyAccessForm::SENT, true);
        }
        $data = $request->all();
        if (is_string($data['email'] ?? null)) {
            $data['email'] = strtolower(trim($data['email']));
        }
        $input = Validator::make($data, EarlyAccessFields::rules(), EarlyAccessFields::messages())->validate();
        $requestEarlyAccess->handle($input, $request->getHost(), $request->ip(), isset($input['source']) ? (string) $input['source'] : null);

        return back()->with(EarlyAccessForm::SENT, true);
    }
}
