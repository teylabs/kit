# Public site

A public site is a host whose pages are mostly public: a landing, help and legal pages, and a sign-in for the few people who run it. It adopts core, shell and session-ui, puts its public pages in the PublicShell, and keeps registration off. It has no workspaces, no workspace pages and sends no invitations. The shell feature shares the `shell` prop itself, so the PublicShell's footer and CTA get their data.

## Adopting it

```sh
composer require tey/kit
php artisan vendor:publish --tag=kit-config
```

List the three features in `config/kit.php`, then migrate:

```php
'features' => ['core', 'shell', 'session-ui'],
```

```sh
php artisan migrate
```

Don't list `workspace-ui`, `workspaces` or `access`. Since 0.6.0 session-ui needs only core and shell, so nothing else comes with it: no workspace or permission tables, no Concierge, Pennant or multitenancy. Your `App\Models\User` stays a plain Laravel user. Without workspace-ui the kit serves no home, dashboard, settings, People or invitation page, and no account pages under `/me` unless you turn on session-ui's account home (`kit.routes.session-ui.account`). See [Auth-only session-ui and workspace-ui](../README.md#auth-only-session-ui-and-workspace-ui).

session-ui's avatars are Media Library items, so run spatie/laravel-medialibrary's `media` migration if your app doesn't have it yet.

An app that adopted this recipe before 0.6.0 has workspaces and access. They keep working while its `kit.features` lists them, and can stay.

## Config

- **`KIT_HOME`** (`kit.home`, `/` by default). Without workspace-ui it's your own page, where sign-in lands. If your landing is at `/`, set `KIT_HOME=/app` (or wherever your signed-in page lives) and serve that route yourself.
- **Registration stays off.** Fortify's `registration` feature is on only when your own `config/fortify.php` lists `Features::registration()` in `features` (since 0.138.1; a file without `features`, or no file, leaves it off). Concierge's `registration.mode` defaults to `closed`; keep it.
- **Sign-in is rate limited.** An empty `fortify.limiters.login`, `two-factor` or `passkeys` names the kit's limiter of that name, defined as Fortify's install stub defines it: 5 a minute for sign-in (by email and address) and two-factor (by the person being challenged, or by address when no sign-in is pending, so junk requests can't lock everyone out), 10 for passkeys (by credential and address). Name your own limiter in `fortify.limiters`, or define your own `RateLimiter::for('login', …)`, and yours is used.
- **The sign-in pages aren't indexed.** Fortify's routes answer with `X-Robots-Tag: noindex, nofollow`, unless a response already carries an `X-Robots-Tag` (your own middleware on `fortify.middleware` keeps its value).
- **No invitations.** The invitation page (`Auth/Invitation/Show`) is workspace-ui's, so it isn't installed. Create the few accounts yourself, from a seeder or `php artisan tinker`.

## The PublicShell

Route your public pages to the PublicShell in your layout callback, and the auth pages to the GuestShell:

```ts
// resources/js/app.ts
layout: (name: string, page) =>
    name.startsWith('Public/') || name === 'Landing' || (name === 'Workspace/Error/Page' && page.props.shell?.kind === 'guest') ? PublicShell
    : name.startsWith('Auth/') ? [GuestShell, { title: undefined, description: undefined }]
    : Layout,
```

The auth pages draw their own h1. Inertia v3 hands a layout the page's props, so a bare `GuestShell` would take the view model's `title` and draw a second h1 above the page's; the props after it clear the shell's title and description.

Pass the CTA's URLs (`sign-in-url="/login"`, and `workspace-url` set to your `kit.home`). See [docs/public-shell.md](public-shell.md) for the slots, widths and PublicMeta.

The shell's host steps apply too: the `@kit/shell` alias in `vite.config.ts` and `tsconfig.json`, and the kit's classes in the TypeScript transformer. The shell feature's manifest lists them; no kit command checks them since 0.18.

## Checking it

`php artisan route:list` shows session-ui's sign-in routes and no workspace routes. With `kit.features` unset or empty the kit registers no feature and logs an error.
