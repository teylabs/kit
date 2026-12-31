# Password managers

Kit fields don't invite password managers. 1Password, LastPass, Bitwarden and the browser's own manager offer to fill or save a login, a one-time code or a card wherever a field looks like one: an invite email, an API key, a webhook secret, a door PIN, a mail server's username. Outside a credential mode, every kit text field renders `autocomplete="off"` (or its own non-login token) with `data-1p-ignore`, `data-lpignore="true"` and `data-bwignore`. Only `credential` opts a field in. Since 0.196.0.

The rest of this page covers the credential modes, what every other field renders, and the audit an app runs in its gates to keep it that way.

## Credential mode is the only way in

`Input`, `PasswordInput` and `<x-kit::input>` take `credential`: `username` (the sign-in email), `current-password`, `new-password` or `one-time-code`. The field then renders that autocomplete token, `data-kit-credential` and none of the opt-outs, and a `PasswordInput` is a real `type="password"` field.

```vue
<Input id="email" name="email" type="email" credential="username" />
<PasswordInput id="password" name="password" credential="current-password" />
<Input id="code" name="code" inputmode="numeric" credential="one-time-code" />
```

A token that names the credential is kept, such as `credential="username" autocomplete="username webauthn"` for passkey autofill. The kit's sign-in, register, reset, forgot-password, confirm-password and two-factor pages, the invitation's sign-up, and Account › Password and Security use these modes. A re-entered current password before a destructive action (delete the workspace, transfer ownership, delete the account, add a passkey) uses `credential="current-password"`, so the manager fills the account's own password.

## Every other field opts out

Without `credential`, a kit field renders:

- `autocomplete="off"`, or the caller's own token when it is not a login or card token: `name`, `tel`, `organization`, `street-address`, `address-line1`, `postal-code`. A login or card token (`username`, `current-password`, `new-password`, `one-time-code`, `webauthn`, `email`, `cc-*`) or `on` renders `off`, and the dev build warns once.
- `data-1p-ignore`, `data-lpignore="true"` and `data-bwignore`.

That covers `Input` (and so `InputMoney`, `ModelSelect`, `RegionSelect`, `SwatchPicker`'s hex field, `AddressFieldset`, `CopyField`, `TextCopy` and the table toolbar's search), `Textarea`, `Composer`, `InputNumber`, `InputSelect` and `InputTags`, `FileInput`, `BulkDrop`, `SearchBox`, the date and time fields (Reka's hidden input too), the Workbench filter, a Dialog's typed confirmation and the early-access form.

`PasswordInput` without `credential` (`secret` for an API key, a token or a signing secret) is a text field masked by `-webkit-text-security` until shown. It is never `type="password"`, so no browser offers to save it. Its toggle reads "Show value" with `secret`. It turns spellcheck, autocapitalize and autocorrect off, but an Android keyboard can still learn the value and suggest it later. The mask is visual only: a screen reader reads the value aloud, as it would any text field, and copying it gives the plain text, where a password field refuses to copy.

## The audit

Two helpers find the fields a manager would treat as a login, a code or a card on a page that isn't a credential page. Each returns one line per offending field, `<input id="…" name="…">: reason`, and an empty list when all is well. A field fails when it has:

- `type="password"`;
- an autocomplete token of a login, code or card (`username`, `current-password`, `new-password`, `one-time-code`, `webauthn`, `email`, `cc-*`);
- an email type, or a name, id, label or placeholder like email, password, PIN, code, key, secret, token or login, without an autocomplete and all three opt-outs;
- a credential mode other than `current-password` (change it with `allow`).

Hidden, checkbox, radio, file, range, colour and button inputs are skipped.

### In a Pest gate, over your source

`PasswordManagerFields::scan()` reads every `.vue`, `.vue.stub` and `.blade.php` file under the paths. Raw `<input>` and `<textarea>` tags are read by the rules above, from their static attributes and the string literals of a bound `:type`, `:name` or `:autocomplete`. The kit's own fields render the opt-outs themselves, so only their `credential` and an `Input` given `type="password"` are read.

On every page, the credential pages included, a kit field (`Input`, `PasswordInput`, `<x-kit::input>`) given a login token without `credential` fails with `autocomplete="current-password" renders off; pass credential="current-password"`. That is the sign-in field this release stops a manager filling, until it says `credential`. The credential pages (`pages/Auth/`, `pages/Workspace/Account/Password/`, `pages/Workspace/Account/Security/` by default) skip every other rule. A path that is not there throws.

```php
use Tey\Kit\Testing\PasswordManagerFields;

it('invites no password manager outside the sign-in pages', function () {
    expect(PasswordManagerFields::scan(resource_path('js')))->toBe([]);
});

// An app whose sign-in pages live elsewhere names them; `allow` lists the credential modes any page may hold.
PasswordManagerFields::scan([resource_path('js'), resource_path('views')], credentialPages: ['pages/Auth/', 'pages/Login/'], allow: ['current-password']);
```

`PasswordManagerFields::html($html)` runs the same rules over rendered HTML, labels included: a Blade page (`$this->get('/sign-in')->getContent()`), an SSR response, or a browser's page content (`$page->content()` in a Pest browser test).

### In a browser test, over the rendered page

`auditPasswordManagerFields(root = document, { allow = ['current-password'] })`, from `@kit/ui`, reads the live DOM, labels and open modals included. Expose it from your app's test entry, or bundle it into the page your Playwright test opens, then assert on every page that isn't a credential page:

```ts
// resources/js/app.ts, test builds only
import { auditPasswordManagerFields } from '@kit/ui';
if (import.meta.env.MODE === 'testing') Object.assign(window, { auditPasswordManagerFields });
```

```js
expect(await page.evaluate(() => window.auditPasswordManagerFields(document))).toEqual([]);
```

## Sweeping an app

1. `composer update tey/kit`, then take the changed session-ui and workspace-ui pages (`php artisan kit:scaffold session-ui --diff`, `kit:scaffold workspace-ui --diff`). Their credential fields now say `credential=`.
2. In your own sign-in pages, replace `autocomplete="username|current-password|new-password|one-time-code"` on a kit field with `credential="…"`. Without it the field renders `autocomplete="off"`, and a `PasswordInput` stops being a password field, so the manager no longer fills it.
3. Add the scan to your gates, and the browser audit to your browser tests if you have them. Fix what they name: a raw `<input>` gets `autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore` (or becomes a kit `Input`), and a raw `type="password"` outside sign-in becomes `<PasswordInput secret>`.

## Coverage

- **`composer test:password-managers`:** `PasswordManagers::attributes()` for plain fields, kept and dropped tokens and each credential mode; `html()` flags exactly the fields marked in `tests/fixtures/password-managers/fields.html`; `scan()` flags exactly the synthetic source's offenders by file and line (script text and comments skipped, a `>` inside a quoted attribute), on the sign-in page only a kit field whose login token renders off, with the credential to pass, and every rule there with no credential pages, and fails closed on a missing path; the kit's own pages, components and Blade views pass; each kit auth page's credential fields use credential mode. `composer test:blade` covers `<x-kit::input>`.
- **Browser (`?password-managers`, `?secret-field`):** every gallery field's text controls carry the opt-outs and `off` or a non-login token, the credential modes their token and none; `auditPasswordManagerFields()` passes the gallery and flags the same fixture fields as the PHP audit; a secret field is masked text until shown. The audit then runs over the kit's rendered pages: the sign-in, register, reset, forgot-password, confirm-password, two-factor and invitation pages (only credential modes), the settings forms, Account › Profile, Password, Security, Delete account and the welcome flow, People's Invite member and Transfer ownership modals, Delete workspace, Agent Integration's Add key modal, Connections, the settings landing and the MCP consent page.
- **Not covered:** a real password manager extension (the checks read the attributes 1Password, LastPass and Bitwarden document, not their heuristics), Safari and Firefox, and a consumer app's own pages until it adds the scan.
