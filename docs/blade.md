# Blade pages with JavaScript off

Some pages must work with JavaScript off, such as a link a customer opens from an email to sign in, or a one-tap approval. Seven Blade components draw them in the kit's look, as plain HTML forms and links: `<x-kit::button>`, `<x-kit::input>`, `<x-kit::field>`, `<x-kit::form-card>`, `<x-kit::action-form>`, `<x-kit::guest-header>` and `<x-kit::pager>`. They need no script and no Vue. `<x-kit::brand />` and `<x-kit::fonts />` go in the page's head as before.

```blade
<x-kit::form-card as="main" class="max-w-md" title="Sign in" description="{{ $business }} takes orders by invitation." :action="route('customer.sign-in.store', ['hub' => $hub])">
    <x-kit::field label="Email" name="email">
        <x-kit::input name="email" type="email" required credential="username" />
    </x-kit::field>
    <x-slot:actions><x-kit::button full>Email me a sign-in link</x-kit::button></x-slot:actions>
</x-kit::form-card>

<x-kit::form-card as="main" class="max-w-md" title="Approve this change?" :action="$action" method="put">
    <x-slot:actions><x-kit::button full>Approve</x-kit::button></x-slot:actions>
    <x-slot:footer>To decline it, <a href="{{ $discussion }}" class="underline">open the discussion</a>.</x-slot:footer>
</x-kit::form-card>

<x-kit::guest-header :name="$business" :href="$home" :logo="$logo" />
<x-kit::form-card as="main" class="max-w-2xl" title="My orders" description="Signed in as {{ $email }}.">
    <x-slot:header-actions><x-kit::action-form :action="route('customer.sign-out')" label="Sign out" variant="outline" /></x-slot:header-actions>
    {{-- the orders --}}
    <x-kit::pager :paginator="$orders" />
</x-kit::form-card>
```

Tailwind skips `vendor/`, so name the components in `resources/css/app.css`, next to the `@source` line for the Vue components (docs/kit-components.md):

```css
@source '../../vendor/tey/kit/resources/views/components';
```

## The components

- `<x-kit::form-card>`: a card with a heading (`title`, an `h1` unless `heading` says otherwise), an optional `description`, the body, then the `actions` slot (a row of buttons) and the `footer` slot (text after the form). The `header-actions` slot sits beside the heading (wrapping under it on a narrow screen) and outside the card's form, so a one-button form such as Sign out can go there. With `action`, the body and actions are a plain `<form>`: `method` is `post` by default, `put`, `patch` and `delete` are spoofed with `@method`, and every method but `get` carries `@csrf`. Without `action`, it is only the card, for a page with nothing to submit ("This link no longer works"). `as` names the card's element, such as `main` when it is the page's only content. The heading names the card.
- `<x-kit::field>`: the label, the control, an optional `description` and the error as an alert, as the Vue Field draws them. The error is `error`, else the validation error for `name`; a bracket name (`items[0][name]`) reads its dot key. With no slot it draws an `<x-kit::input>` for `name`. The root carries `data-field-name`.
- `<x-kit::input>`: a text input. `id` defaults to `name`, and the value is the old input, else `value` (never for a password). Inside a field it reads the field's error, is `aria-invalid`, and is described by the field's error line. A slotted input names the field's description with `described-by="<id>-description"`. Other attributes (`type`, `required`, `autocomplete`) land on the input. It renders `autocomplete="off"` (or your own token, unless it is a login or card token) with `data-1p-ignore`, `data-lpignore="true"` and `data-bwignore`; `credential` (`username`, `current-password`, `new-password`, `one-time-code`) is the only way to invite a password manager, as on a sign-in page ([docs/password-managers.md](password-managers.md)).
- `<x-kit::button>`: a submit button by default (`type`). `href` makes it a link styled as the button. `variant` is `primary`, `outline`, `ghost` or `destructive`, and `full` stretches it across the form. Every button is at least 44px tall. Since 0.138 the outline button sets its own `text-foreground`, so it reads as a button inside muted text (a card's footer); only `ghost` takes its container's colour.
- `<x-kit::action-form>`: a form that is one button, such as Sign out, so the page has no raw `<form>` (which the `form.frame` adoption surface reads as hand-rolled). It posts to `action` with `@csrf`; `method` is `post` by default, `put`, `patch` and `delete` are spoofed, and `get` carries no token. The button's text is the slot, else `label`; `variant` and `full` are the button's, and other attributes land on the button.
- `<x-kit::guest-header>`: the lockup over a guest page's card, as the Vue GuestShell draws it: a `<header>` with a link home (`href`, the app's root by default) holding the `logo` image (and `logo-dark` under `.dark`), or the name's initial beside the name. `name` defaults to `app.name` and names the logo.
- `<x-kit::pager>`: Newer and Older for a list newest first, as outline buttons in a `<nav aria-label="Pages">` around "Page 2 of 5", which stays centred when only one of them shows. Give it a Laravel `paginator` (Newer is its previous page, Older its next; a simple paginator says the page without a count), or `newer`, `older`, `page` and `pages`. It draws nothing when there is one page. `newer-label`, `older-label` and `label` change the words.

Dark mode follows the page's `.dark` class, as the rest of the kit does. Set it on the server from the appearance cookie, so it needs no script either.

Hooks: `data-kit-form-card`, `data-kit-form-card-header-actions`, `data-kit-form-actions`, `data-kit-button` (the variant), `data-field-name`, `data-kit-action-form`, `data-kit-guest-header`, `data-kit-guest-lockup`, `data-kit-pager`, `data-kit-pager-newer`, `data-kit-pager-older`, `data-kit-pager-page`.

## Coverage

- **Render (`composer test:blade`, tests/BladeComponentsCheck.php):** on a synthetic app with a session and an error bag, a sign-in page and an approval page render a plain POST `<form>` with the CSRF token, a spoofed `PUT`, a label for the input, the old value, `aria-invalid` and `aria-describedby` naming only rendered lines, the error as an alert, and no script. A bare input describes nothing it doesn't render, a field's own error wins over the bag, a bracket name reads its dot key, `delete` is spoofed and `get` carries no token. An orders page puts Sign out (an action form with the token) in the header actions beside the heading, under the guest header, with a pager linking Newer (`rel=prev`) and Older (`rel=next`); the outline button alone sets `text-foreground`, an action form spoofs `delete`, a paginator's first page has Older only (with an empty first column, so the page stays centred), a simple paginator gives no count and one page draws no pager. The renders must match the snapshots in `browser/blade/` (`--write` refreshes them).
- **Browser, JavaScript off (`Blade components` in browser/run.mjs):** the snapshots, styled by the browser build's Tailwind, on a stand-in origin. The label focuses the input, Enter posts the email with the token, and Sign in and Approve post the spoofed `PUT`. On the orders page the lockup links home, Newer and Older link the pages, Sign out sits beside the heading at 1280px and posts the token, and the footer's outline button keeps the foreground colour. Then, with scripts on for axe: light and dark at 1280 and 390px, no sideways scroll, a painted card, every button 44px, Sign out inside its row, "Page N of M" within 1px of the pager's centre on its first, a middle and its last page (Older only, both, Newer only), axe with contrast.
- **Adoption:** the surface `form.blade` reads raw `<button>` and `<label>` tags in Blade views as hand-rolled (`blade-no-js-hand-rolled`, an app's two email-link pages), and those pages rebuilt on `<x-kit::form-card>`, field, input, button, action form, guest header and pager as adopted (`blade-no-js-adopted`). Since 0.138, `form.frame` counts `<x-kit::form-card>` and `<x-kit::action-form>`, so that app, with no raw `<form>` left, reads as adopted there too, and `has-forms` counts the kit's Blade form tags, so an app whose only forms are the kit's still has forms. tey/standards 0.33 or later reads a component's tag in Blade views under `resources/views` (`<x-kit::form-card>` for `FormCard`). A Vue app on the kit's Vue `FormCard`, `Field`, `Input` or `Button` also reads as adopted.
- **Not covered:** a host's real session middleware and a screen-reader run.
